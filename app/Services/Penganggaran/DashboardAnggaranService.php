<?php

namespace App\Services\Penganggaran;

use App\Models\Organisasi\Unit;
use App\Models\Penganggaran\RkaPembiayaan;
use App\Models\Penganggaran\RkaPendapatan;
use App\Models\Penjadwalan\Jadwal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 13b: Dashboard Anggaran. Semua angka anggaran pada satu jadwal acuan TA aktif, dibatasi cakupan unit user.
 *
 * Jadwal acuan bawaan: DPA aktif → jadwal bukan draft terbaru → jadwal terbaru. Pagu sub kegiatan = pagu acuan
 * (pagu rincian bila sudah dirinci, selainnya pagu indikatif; RenjaService::paguAcuan).
 */
class DashboardAnggaranService
{
    /** Awalan kode akun belanja (Permendagri 90): hibah, bantuan sosial, bantuan keuangan. */
    public const AKUN = ['hibah' => '5.1.05', 'bansos' => '5.1.06', 'bankeu' => '5.4.02'];

    public const STATUS = ['draft' => 'Draft', 'diajukan' => 'Diajukan', 'verifikasi_tapd' => 'Verifikasi TAPD', 'ditolak' => 'Ditolak',
        'divalidasi' => 'Divalidasi', 'ditetapkan' => 'Ditetapkan', 'dikunci' => 'Dikunci'];

    private const PAGU = 'CASE WHEN s.pagu_rincian > 0 THEN s.pagu_rincian ELSE s.pagu_indikatif END';

    public function __construct(private readonly int $tahun, private readonly User $user) {}

    public static function untuk(User $user): self
    {
        return new self((int) session('tahun_anggaran', now()->year), $user);
    }

    /** @return Collection<int, Jadwal> */
    public function daftarJadwal(): Collection
    {
        return Jadwal::query()->where('tahun_anggaran', $this->tahun)->orderByDesc('is_dpa_aktif')->orderByDesc('waktu_mulai')->orderByDesc('id')->get();
    }

    public function jadwalAcuan(?int $id = null): ?Jadwal
    {
        $daftar = $this->daftarJadwal();

        return ($id ? $daftar->firstWhere('id', $id) : null)
            ?? $daftar->firstWhere('is_dpa_aktif', true)
            ?? $daftar->firstWhere(fn ($j) => $j->status !== 'draft')
            ?? $daftar->first();
    }

    /** Pendapatan, belanja, surplus/defisit, pembiayaan & SiLPA. @return array<string, string> */
    public function apbd(Jadwal $j): array
    {
        $belanja = $this->nilai($this->subKeg($j)->selectRaw('COALESCE(SUM('.self::PAGU.'), 0) AS n'));
        $pendapatan = $this->nilai(RkaPendapatan::query()->where('id_jadwal', $j->id)->aksesUnit($this->user)->selectRaw('COALESCE(SUM(nilai), 0) AS n'));
        $pembiayaan = fn (string $arah) => $this->nilai(RkaPembiayaan::query()->join('akun', 'akun.id', '=', 'rka_pembiayaan.id_akun')
            ->where('rka_pembiayaan.id_jadwal', $j->id)->aksesUnit($this->user)
            ->where('akun.kode_akun', 'like', RkaPembiayaanService::ARAH[$arah].'%')->selectRaw('COALESCE(SUM(rka_pembiayaan.nilai), 0) AS n'));
        $terima = $pembiayaan('penerimaan');
        $keluar = $pembiayaan('pengeluaran');
        $surplus = bcsub($pendapatan, $belanja, 2);
        $netto = bcsub($terima, $keluar, 2);

        return ['pendapatan' => $pendapatan, 'belanja' => $belanja, 'surplus' => $surplus, 'penerimaan' => $terima, 'pengeluaran' => $keluar,
            'netto' => $netto, 'silpa' => bcadd($surplus, $netto, 2)];
    }

    /** Σ pagu sub kegiatan yang dipetakan ke label SPM / kemiskinan ekstrem. @return array{spm: string, kemiskinan: string} */
    public function tematik(Jadwal $j): array
    {
        $label = fn (string $tabel) => $this->nilai($this->subKeg($j)->whereIn('s.id_sub_kegiatan', DB::table($tabel)->where('tahun_anggaran', $this->tahun)
            ->where('active', true)->select('id_sub_kegiatan'))->selectRaw('COALESCE(SUM('.self::PAGU.'), 0) AS n'));

        return ['spm' => $label('mapping_spm_subkegiatan'), 'kemiskinan' => $label('mapping_kemiskinan_subkegiatan')];
    }

    /** Σ rincian belanja aktif per jenis (hibah, bansos, bankeu). @return array<string, string> */
    public function belanjaKhusus(Jadwal $j): array
    {
        $kasus = collect(self::AKUN)->map(fn ($kode, $jenis) => "WHEN a.kode_akun LIKE '$kode%' THEN '$jenis'")->implode(' ');
        $total = DB::table('rka_rincian as r')
            ->join('rka_kelompok as k', 'k.id', '=', 'r.id_kelompok')
            ->join('sub_keg_bl as s', 's.id', '=', 'k.id_sub_keg_bl')
            ->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->where('s.id_jadwal', $j->id)->where('r.is_aktif', true)
            ->whereNull('r.deleted_at')->whereNull('k.deleted_at')->whereNull('s.deleted_at')
            ->when(! $this->user->aksesSemuaUnit(), fn ($q) => $q->whereIn('s.id_unit', $this->user->unitIdsAkses()))
            ->groupBy('jenis')->selectRaw("CASE $kasus END AS jenis, SUM(r.total_harga) AS total")
            ->havingNotNull('jenis')->pluck('total', 'jenis');

        return collect(self::AKUN)->map(fn ($k, $jenis) => bcadd((string) ($total[$jenis] ?? '0'), '0', 2))->all();
    }

    /**
     * Jumlah dokumen per jenis per status, dan jumlah yang menunggu verifikasi TAPD.
     *
     * @return array{per_jenis: array<string, array<string, int>>, menunggu: int}
     */
    public function progres(Jadwal $j): array
    {
        $hitung = fn (Builder|QueryBuilder $q, string $kolom) => ($q instanceof Builder ? $q->toBase() : $q)->groupBy($kolom)->selectRaw("$kolom AS status, COUNT(*) AS n")->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all();
        $perJenis = [
            'sub_keg_bl' => $hitung($this->subKeg($j), 's.status'),
            'rka_pendapatan' => $hitung(RkaPendapatan::query()->where('id_jadwal', $j->id)->aksesUnit($this->user), 'status'),
            'rka_pembiayaan' => $hitung(RkaPembiayaan::query()->where('id_jadwal', $j->id)->aksesUnit($this->user), 'status'),
        ];

        return ['per_jenis' => $perJenis,
            'menunggu' => collect($perJenis)->sum(fn ($s) => ($s['diajukan'] ?? 0) + ($s['verifikasi_tapd'] ?? 0))];
    }

    /**
     * Pagu indikatif vs Σ rincian per SKPD (sub unit digabung ke SKPD induknya), urut pagu terbesar.
     *
     * @return Collection<int, array{kode_unit: string, nama_unit: string, sub_kegiatan: int, pagu_indikatif: string, rincian: string, selisih: string, persen: float}>
     */
    public function paguPerSkpd(Jadwal $j): Collection
    {
        return $this->subKeg($j)->join('unit as u', 'u.id', '=', 's.id_unit')->join('unit as skpd', 'skpd.id', '=', DB::raw('COALESCE(u.id_induk, u.id)'))
            ->groupBy('skpd.id', 'skpd.kode_unit', 'skpd.nama_unit')
            ->selectRaw('skpd.kode_unit, skpd.nama_unit, COUNT(*) AS sub_kegiatan, SUM(s.pagu_indikatif) AS pagu_indikatif, SUM(s.pagu_rincian) AS rincian')
            ->orderByDesc('pagu_indikatif')->get()
            ->map(function ($r) {
                $pagu = bcadd((string) $r->pagu_indikatif, '0', 2);
                $rinci = bcadd((string) $r->rincian, '0', 2);

                return ['kode_unit' => $r->kode_unit, 'nama_unit' => $r->nama_unit, 'sub_kegiatan' => (int) $r->sub_kegiatan, 'pagu_indikatif' => $pagu,
                    'rincian' => $rinci, 'selisih' => bcsub($pagu, $rinci, 2),
                    'persen' => bccomp($pagu, '0', 2) > 0 ? round((float) bcdiv(bcmul($rinci, '100', 4), $pagu, 4), 1) : 0.0];
            });
    }

    /** Jumlah SKPD & sub unit dalam cakupan. @return array{skpd: int, sub_unit: int} */
    public function jumlahUnit(): array
    {
        $n = Unit::query()->where('tahun_anggaran', $this->tahun)->aksesUnit($this->user)->groupBy('is_skpd')->selectRaw('is_skpd, COUNT(*) AS n')->pluck('n', 'is_skpd');

        return ['skpd' => (int) ($n[1] ?? 0), 'sub_unit' => (int) ($n[0] ?? 0)];
    }

    public function terakhirDiubah(Jadwal $j): ?string
    {
        return $this->subKeg($j)->max('s.updated_at');
    }

    // ------------------------------------------------------------------ bantuan

    /** Query builder biasa (bukan Eloquent): scope soft delete Eloquent memakai nama tabel penuh, tidak cocok dengan alias. */
    private function subKeg(Jadwal $j): QueryBuilder
    {
        return DB::table('sub_keg_bl as s')->where('s.id_jadwal', $j->id)->whereNull('s.deleted_at')
            ->when(! $this->user->aksesSemuaUnit(), fn ($q) => $q->whereIn('s.id_unit', $this->user->unitIdsAkses()));
    }

    private function nilai(Builder|QueryBuilder $q): string
    {
        return bcadd((string) (($q instanceof Builder ? $q->toBase() : $q)->value('n') ?? '0'), '0', 2);
    }
}
