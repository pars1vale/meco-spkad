<?php

namespace App\Services\Spd;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Spd\Akpd;
use App\Models\User;
use App\Services\Dpa\DpaService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12i: Anggaran Kas Pemerintah Daerah (AKPD) belanja, acuan SIPD-RI.
 *
 * Satu AKPD per jadwal DPA aktif × SKPD (unit tanpa induk, mencakup sub unitnya) × jenis. Dikelola hanya oleh Kuasa
 * BUD / BUD (permission akpd.*; super-admin lewat Gate::before). Saat dibuka, RAK penetapan (rak_rincian lewat
 * dpa_rincian.id_rincian_asal) disalin per rincian DPA belanja sah per bulan; RAK tidak disentuh.
 */
class AkpdService
{
    public const STATUS = ['belum' => 'Belum dibuka', 'dibuka' => 'Dibuka', 'dikunci' => 'Dikunci', 'divalidasi' => 'Divalidasi'];

    public const WARNA = ['belum' => 'secondary', 'dibuka' => 'primary', 'dikunci' => 'warning', 'divalidasi' => 'success'];

    public const JENIS = 'belanja'; // AKPD pendapatan & pembiayaan menyusul (12i4, 12i5)

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly SisaPaguService $pagu,
    ) {}

    public function jadwal(int $tahun): ?Jadwal
    {
        return $this->pagu->jadwalDpaAktif($tahun);
    }

    /**
     * Daftar SKPD dalam cakupan yang punya DPA belanja sah pada jadwal DPA aktif, beserta anggaran DPA, RAK penetapan,
     * total AKPD dan status. Filter: status (belum/dibuka/dikunci/divalidasi), q (kode / nama SKPD).
     *
     * @return array{baris: Collection<int, array<string, mixed>>, total: array<string, string>}
     */
    public function daftar(User $user, int $tahun, array $f = []): array
    {
        $kosong = ['baris' => collect(), 'total' => ['anggaran' => '0.00', 'rak' => '0.00', 'akpd' => '0.00']];
        $jadwal = $this->jadwal($tahun);
        if ($jadwal === null) {
            return $kosong;
        }

        $rak = DB::table('rak_rincian')->groupBy('id_rincian')->selectRaw('id_rincian, SUM(nilai) AS nilai');
        $dasar = $this->dasar($jadwal->id)
            ->leftJoinSub($rak, 'rak', 'rak.id_rincian', '=', 'r.id_rincian_asal')
            ->when(! $user->aksesSemuaUnit(), fn ($q) => $q->whereIn(DB::raw('COALESCE(u.id_induk, u.id)'), $user->unitIdsAkses($tahun) ?: [0]))
            ->groupBy(DB::raw('COALESCE(u.id_induk, u.id)'))
            ->selectRaw('COALESCE(u.id_induk, u.id) AS id_skpd, SUM(r.total_harga) AS anggaran, SUM(COALESCE(rak.nilai, 0)) AS rak, COUNT(r.id) AS jumlah_rincian')
            ->get()->keyBy('id_skpd');

        $akpd = Akpd::query()->where('id_jadwal', $jadwal->id)->where('jenis', self::JENIS)->whereIn('id_unit', $dasar->keys())
            ->withSum('rincian as total', 'nilai')->get()->keyBy('id_unit');
        $unit = Unit::query()->whereIn('id', $dasar->keys())->orderBy('kode_unit')->get(['id', 'kode_unit', 'nama_unit']);

        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $baris = $unit->map(function (Unit $u) use ($dasar, $akpd) {
            $d = $dasar[$u->id];
            $a = $akpd[$u->id] ?? null;

            return [
                'id_unit' => $u->id, 'kode_unit' => $u->kode_unit, 'nama_unit' => $u->nama_unit,
                'anggaran' => self::uang($d->anggaran), 'rak' => self::uang($d->rak), 'selisih_rak' => bcsub(self::uang($d->anggaran), self::uang($d->rak), 2),
                'jumlah_rincian' => (int) $d->jumlah_rincian,
                'id_akpd' => $a?->id, 'status' => $a?->status ?? 'belum', 'akpd' => $a ? self::uang($a->total) : null,
                'selisih_akpd' => $a ? bcsub(self::uang($d->anggaran), self::uang($a->total), 2) : null,
            ];
        })->filter(fn ($b) => (empty($f['status']) || $b['status'] === $f['status'])
            && ($q === '' || str_contains(mb_strtolower($b['kode_unit'].' '.$b['nama_unit']), $q)))->values();

        return ['baris' => $baris, 'total' => [
            'anggaran' => self::jumlah($baris, 'anggaran'), 'rak' => self::jumlah($baris, 'rak'), 'akpd' => self::jumlah($baris, 'akpd'),
        ]];
    }

    /** Jumlah SKPD per status pada daftar (sebelum filter status). @return array<string, int> */
    public function ringkasStatus(Collection $baris): array
    {
        return array_map(fn ($s) => $baris->where('status', $s)->count(), array_combine(array_keys(self::STATUS), array_keys(self::STATUS)));
    }

    /** Buka AKPD SKPD pada jadwal DPA aktif: dokumen lahir berstatus dibuka dan RAK penetapan disalin. */
    public function buka(int $idUnit, int $tahun): Akpd
    {
        $jadwal = $this->jadwal($tahun) ?? throw new AturanBisnisException('Belum ada jadwal DPA aktif pada TA '.$tahun.'. Jadikan jadwal DPA aktif di menu Penjadwalan.');
        $unit = Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->find($idUnit)
            ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        if ($unit->id_induk !== null) {
            throw new AturanBisnisException('AKPD dibuka per SKPD; sub unit ikut dalam AKPD SKPD induknya.');
        }
        if (! $this->dasar($jadwal->id)->where(fn ($q) => $q->where('u.id', $unit->id)->orWhere('u.id_induk', $unit->id))->exists()) {
            throw new AturanBisnisException('SKPD ini belum punya DPA belanja yang disahkan pada jadwal DPA aktif.');
        }

        return DB::transaction(function () use ($jadwal, $unit, $tahun) {
            $ada = Akpd::withTrashed()->where('id_jadwal', $jadwal->id)->where('id_unit', $unit->id)->where('jenis', self::JENIS)->lockForUpdate()->first();
            if ($ada) {
                throw new AturanBisnisException('AKPD '.$unit->nama_unit.' pada jadwal ini sudah dibuka (status: '.(self::STATUS[$ada->status] ?? $ada->status).').');
            }

            $akpd = new Akpd(['id_jadwal' => $jadwal->id, 'tahun_anggaran' => $tahun, 'id_unit' => $unit->id, 'jenis' => self::JENIS]);
            $this->workflow->catatPembuatan($akpd, 'buka');

            $sekarang = now();
            DB::table('akpd_rincian')->insertUsing(['id_akpd', 'id_dpa_rincian', 'bulan', 'nilai', 'created_at', 'updated_at'],
                $this->dasar($jadwal->id)
                    ->join('rak_rincian as k', 'k.id_rincian', '=', 'r.id_rincian_asal')
                    ->where(fn ($q) => $q->where('u.id', $unit->id)->orWhere('u.id_induk', $unit->id))
                    ->where('k.nilai', '<>', 0)
                    ->selectRaw('?, r.id, k.bulan, k.nilai, ?, ?', [$akpd->id, $sekarang, $sekarang]));

            return $akpd;
        });
    }

    /** Selisih anggaran DPA − AKPD SKPD (untuk pesan setelah dibuka). */
    public function selisih(Akpd $akpd): string
    {
        $anggaran = $this->dasar($akpd->id_jadwal)->where(fn ($q) => $q->where('u.id', $akpd->id_unit)->orWhere('u.id_induk', $akpd->id_unit))->sum('r.total_harga');

        return bcsub(self::uang($anggaran), self::uang($akpd->rincian()->sum('nilai')), 2);
    }

    /** Rincian DPA belanja sah pada jadwal (alias d = dpa, r = dpa_rincian, u = unit dokumen DPA). */
    private function dasar(int $idJadwal): Builder
    {
        return DB::table('dpa as d')
            ->join('dpa_rincian as r', 'r.id_dpa', '=', 'd.id')
            ->join('unit as u', 'u.id', '=', 'd.id_unit')
            ->where('d.id_jadwal', $idJadwal)->where('d.jenis', 'belanja')->whereIn('d.status', DpaService::STATUS_SAH)->whereNull('d.deleted_at');
    }

    private static function uang(mixed $v): string
    {
        return bcadd((string) ($v ?? 0), '0', 2);
    }

    private static function jumlah(Collection $baris, string $kolom): string
    {
        return $baris->reduce(fn ($c, $b) => bcadd($c, (string) ($b[$kolom] ?? 0), 2), '0.00');
    }
}
