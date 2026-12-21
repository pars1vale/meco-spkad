<?php

namespace App\Services\Spd;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Spd\Akpd;
use App\Models\User;
use App\Services\Dpa\DpaService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Penganggaran\RakService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12i: Anggaran Kas Pemerintah Daerah (AKPD) belanja, pendapatan & pembiayaan, acuan SIPD-RI.
 *
 * Satu AKPD per jadwal DPA aktif × SKPD (unit tanpa induk, mencakup sub unitnya) × jenis. Dikelola hanya oleh Kuasa
 * BUD / BUD (permission akpd.*; super-admin lewat Gate::before). Saat dibuka, RAK penetapan (rak_rincian lewat
 * dpa_rincian.id_rincian_asal) disalin per rincian DPA belanja sah per bulan; RAK tidak disentuh.
 *
 * Perbaikan (12i2), hanya saat status dibuka:
 *  - setiap rincian yang disimpan: nilai ≥ 0, Σ 12 bulan = anggaran rincian DPA; bulan bernilai 0 tidak disimpan
 *  - bagi rata per sub kegiatan / rincian ke bulan pelaksanaan sub kegiatan (sama dengan RakService::rata)
 *  - AKPD kumulatif s.d. akhir periode tiap SPD yang sudah diajukan/diotorisasi/dikunci (pada level kebijakan SPD)
 *    tidak boleh lebih kecil dari SPD kumulatif s.d. periode itu
 *
 * Kunci & validasi (12i3): kunci (Kuasa BUD / BUD) dan validasi (BUD) mensyaratkan jadwal AKPD masih DPA aktif, seluruh
 * rincian Σ AKPD = anggaran, dan tidak ada SPD terbit yang melebihi AKPD. Buka ulang / batal validasi wajib alasan.
 * AKPD divalidasi menjadi batas anggaran kas SPD SKPD itu (SpdService::dasarDpa); selainnya SPD memakai RAK penetapan.
 *
 * Pendapatan (12i4): rincian DPA pendapatan sah SKPD (+ sub unit) per bulan. RKA pendapatan tidak punya rencana per bulan,
 * jadi saat dibuka nilai awal dibagi rata Januari–Desember (sen, sisa ke Desember). Tanpa sub kegiatan & tanpa batas SPD;
 * posisi per bulan membandingkan AKPD dengan realisasi (STS pendapatan diterima BUD menurut tanggal terima).
 *
 * Pembiayaan (12i5): seperti pendapatan (rincian DPA pembiayaan sah 6.1 & 6.2, nilai awal dibagi rata Januari–Desember).
 * Posisi per bulan dipisah penerimaan, pengeluaran & netto: AKPD, realisasi (penerimaan disahkan menurut tanggal terima;
 * SP2D LS Pembiayaan terbit/cair menurut tanggal SP2D) dan SPD pembiayaan terbit kumulatif.
 * Rekening pengeluaran (6.2) dijaga terhadap SPD pembiayaan terbit (level 'pembiayaan', per akun); AKPD pembiayaan
 * divalidasi menjadi batas anggaran kas baris pembiayaan SPD SKPD itu.
 */
class AkpdService
{
    public const STATUS = ['belum' => 'Belum dibuka', 'dibuka' => 'Dibuka', 'dikunci' => 'Dikunci', 'divalidasi' => 'Divalidasi'];

    public const WARNA = ['belum' => 'secondary', 'dibuka' => 'primary', 'dikunci' => 'warning', 'divalidasi' => 'success'];

    public const BELANJA = 'belanja';

    public const PEMBIAYAAN = 'pembiayaan';

    public const JENIS = ['belanja' => 'Belanja', 'pendapatan' => 'Pendapatan', 'pembiayaan' => 'Pembiayaan'];

    /** SPD yang sudah mengikat anggaran kas: tidak boleh dilampaui ke bawah oleh perbaikan AKPD. */
    public const SPD_TERBIT = ['diajukan', 'diotorisasi_bud', 'dikunci'];

    /** Aksi alur setelah dibuka (config/dokumen_workflow.php 'akpd'). */
    public const AKSI = ['kunci', 'buka-ulang', 'validasi', 'batal-validasi'];

    public const BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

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
    public function daftar(User $user, int $tahun, array $f = [], string $jenis = self::BELANJA): array
    {
        $kosong = ['baris' => collect(), 'total' => ['anggaran' => '0.00', 'rak' => '0.00', 'akpd' => '0.00']];
        $jadwal = $this->jadwal($tahun);
        if ($jadwal === null) {
            return $kosong;
        }

        $rak = DB::table('rak_rincian')->groupBy('id_rincian')->selectRaw('id_rincian, SUM(nilai) AS nilai');
        $dasar = $this->dasar($jadwal->id, $jenis)
            ->leftJoinSub($rak, 'rak', 'rak.id_rincian', '=', 'r.id_rincian_asal')
            ->when(! $user->aksesSemuaUnit(), fn ($q) => $q->whereIn(DB::raw('COALESCE(u.id_induk, u.id)'), $user->unitIdsAkses($tahun) ?: [0]))
            ->groupBy(DB::raw('COALESCE(u.id_induk, u.id)'))
            ->selectRaw('COALESCE(u.id_induk, u.id) AS id_skpd, SUM(r.total_harga) AS anggaran, SUM(COALESCE(rak.nilai, 0)) AS rak, COUNT(r.id) AS jumlah_rincian')
            ->get()->keyBy('id_skpd');

        $akpd = Akpd::query()->where('id_jadwal', $jadwal->id)->where('jenis', $jenis)->whereIn('id_unit', $dasar->keys())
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

    /**
     * Buka AKPD SKPD pada jadwal DPA aktif: dokumen lahir berstatus dibuka; belanja menyalin RAK penetapan, pendapatan
     * dibagi rata Januari–Desember.
     */
    public function buka(int $idUnit, int $tahun, string $jenis = self::BELANJA): Akpd
    {
        if (! isset(self::JENIS[$jenis])) {
            throw new AturanBisnisException('Jenis AKPD tidak dikenal.');
        }
        $jadwal = $this->jadwal($tahun) ?? throw new AturanBisnisException('Belum ada jadwal DPA aktif pada TA '.$tahun.'. Jadikan jadwal DPA aktif di menu Penjadwalan.');
        $unit = Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->find($idUnit)
            ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        if ($unit->id_induk !== null) {
            throw new AturanBisnisException('AKPD dibuka per SKPD; sub unit ikut dalam AKPD SKPD induknya.');
        }
        if (! $this->dasar($jadwal->id, $jenis)->where(fn ($q) => $q->where('u.id', $unit->id)->orWhere('u.id_induk', $unit->id))->exists()) {
            throw new AturanBisnisException("SKPD ini belum punya DPA $jenis yang disahkan pada jadwal DPA aktif.");
        }

        return DB::transaction(function () use ($jadwal, $unit, $tahun, $jenis) {
            $ada = Akpd::withTrashed()->where('id_jadwal', $jadwal->id)->where('id_unit', $unit->id)->where('jenis', $jenis)->lockForUpdate()->first();
            if ($ada) {
                throw new AturanBisnisException('AKPD '.($jenis === self::BELANJA ? '' : $jenis.' ').$unit->nama_unit.' pada jadwal ini sudah dibuka (status: '.(self::STATUS[$ada->status] ?? $ada->status).').');
            }

            $akpd = new Akpd(['id_jadwal' => $jadwal->id, 'tahun_anggaran' => $tahun, 'id_unit' => $unit->id, 'jenis' => $jenis]);
            $this->workflow->catatPembuatan($akpd, 'buka');

            if ($jenis !== self::BELANJA) {
                foreach ($this->rincianSkpd($akpd)->get(['r.id', 'r.total_harga']) as $r) {
                    $this->tulis($akpd, (int) $r->id, RakService::rata((string) $r->total_harga, 1, 12));
                }

                return $akpd;
            }

            $sekarang = now();
            DB::table('akpd_rincian')->insertUsing(['id_akpd', 'id_dpa_rincian', 'bulan', 'nilai', 'created_at', 'updated_at'],
                $this->dasar($jadwal->id, $jenis)
                    ->join('rak_rincian as k', 'k.id_rincian', '=', 'r.id_rincian_asal')
                    ->where(fn ($q) => $q->where('u.id', $unit->id)->orWhere('u.id_induk', $unit->id))
                    ->where('k.nilai', '<>', 0)
                    ->selectRaw('?, r.id, k.bulan, k.nilai, ?, ?', [$akpd->id, $sekarang, $sekarang]));

            return $akpd;
        });
    }

    /** AKPD dalam cakupan pada TA aktif. */
    public function cari(int $id): Akpd
    {
        return Akpd::query()->tahun()->aksesUnit()->with(['unit', 'jadwal'])->findOrFail($id);
    }

    /**
     * Ringkasan per sub kegiatan AKPD: anggaran, RAK, AKPD, jumlah rincian yang Σ AKPD ≠ anggaran.
     *
     * @return Collection<int, object>
     */
    public function subKegiatan(Akpd $akpd): Collection
    {
        $rak = DB::table('rak_rincian')->groupBy('id_rincian')->selectRaw('id_rincian, SUM(nilai) AS nilai');
        $isi = DB::table('akpd_rincian')->where('id_akpd', $akpd->id)->groupBy('id_dpa_rincian')->selectRaw('id_dpa_rincian, SUM(nilai) AS nilai');

        return $this->rincianSkpd($akpd)
            ->join('sub_keg_bl as s', 's.id', '=', 'd.id_sub_keg_bl')
            ->join('sub_kegiatan as sk', 'sk.id', '=', 's.id_sub_kegiatan')
            ->join('unit as us', 'us.id', '=', 's.id_unit')
            ->leftJoinSub($rak, 'rak', 'rak.id_rincian', '=', 'r.id_rincian_asal')
            ->leftJoinSub($isi, 'isi', 'isi.id_dpa_rincian', '=', 'r.id')
            ->groupBy('s.id', 'sk.kode_lengkap', 'sk.nama_sub_kegiatan', 'us.kode_unit', 'us.nama_unit', 'us.id_induk')
            ->orderBy('sk.kode_lengkap')->orderBy('us.kode_unit')
            ->selectRaw('s.id, sk.kode_lengkap, sk.nama_sub_kegiatan, us.kode_unit, us.nama_unit, us.id_induk IS NOT NULL AS sub_unit,
                SUM(r.total_harga) AS anggaran, SUM(COALESCE(rak.nilai, 0)) AS rak, SUM(COALESCE(isi.nilai, 0)) AS akpd,
                SUM(CASE WHEN COALESCE(isi.nilai, 0) <> r.total_harga THEN 1 ELSE 0 END) AS selisih, COUNT(r.id) AS jumlah')
            ->get();
    }

    /**
     * Rincian DPA satu sub kegiatan (belanja) atau seluruh rincian SKPD (pendapatan, $idSubKegBl null) beserta RAK & AKPD
     * per bulan.
     *
     * @return Collection<int, object> tiap baris: id, kode_akun, nama_akun, uraian, total_harga, nama_unit, sub_unit, rak[bulan], akpd[bulan]
     */
    public function rincian(Akpd $akpd, ?int $idSubKegBl = null): Collection
    {
        $baris = $this->rincianSkpd($akpd)->when($idSubKegBl !== null, fn ($q) => $q->where('d.id_sub_keg_bl', $idSubKegBl))
            ->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->orderBy('u.kode_unit')->orderBy('a.kode_akun')->orderBy('r.urutan')->orderBy('r.id')
            ->get(['r.id', 'r.id_rincian_asal', 'a.kode_akun', 'a.nama_akun', 'r.uraian', 'r.total_harga', 'u.nama_unit', DB::raw('u.id_induk IS NOT NULL AS sub_unit')]);
        $rak = DB::table('rak_rincian')->whereIn('id_rincian', $baris->pluck('id_rincian_asal')->filter())->get()->groupBy('id_rincian');
        $isi = DB::table('akpd_rincian')->where('id_akpd', $akpd->id)->whereIn('id_dpa_rincian', $baris->pluck('id'))->get()->groupBy('id_dpa_rincian');

        return $baris->each(function ($r) use ($rak, $isi) {
            $r->rak = ($rak[$r->id_rincian_asal] ?? collect())->pluck('nilai', 'bulan')->all();
            $r->akpd = ($isi[$r->id] ?? collect())->pluck('nilai', 'bulan')->all();
        });
    }

    /**
     * Posisi per bulan seluruh SKPD: RAK, AKPD, AKPD kumulatif, SPD terbit kumulatif s.d. akhir periode SPD (belanja);
     * untuk pendapatan kolom realisasi = STS pendapatan diterima BUD (menurut bulan tanggal terima) & kumulatifnya.
     *
     * @return array<int, array<string, string|null>> bulan => [rak, akpd, kumulatif, spd, realisasi, realisasi_kumulatif]
     */
    public function bulanan(Akpd $akpd): array
    {
        if ($akpd->jenis === self::PEMBIAYAAN) {
            return $this->bulananPembiayaan($akpd);
        }
        $rak = $this->rincianSkpd($akpd)->join('rak_rincian as k', 'k.id_rincian', '=', 'r.id_rincian_asal')
            ->groupBy('k.bulan')->selectRaw('k.bulan, SUM(k.nilai) AS nilai')->pluck('nilai', 'bulan');
        $isi = DB::table('akpd_rincian')->where('id_akpd', $akpd->id)->groupBy('bulan')->selectRaw('bulan, SUM(nilai) AS nilai')->pluck('nilai', 'bulan');
        $spd = DB::table('spd_rincian as r')->join('spd as p', 'p.id', '=', 'r.id_spd')
            ->where('p.id_unit', $akpd->id_unit)->where('p.tahun_anggaran', $akpd->tahun_anggaran)->whereIn('p.status', self::SPD_TERBIT)->whereNull('p.deleted_at')
            ->where('r.level', '!=', 'pembiayaan')
            ->groupBy('p.periode_bulan_akhir')->selectRaw('p.periode_bulan_akhir AS bulan, SUM(r.nilai) AS nilai')->pluck('nilai', 'bulan');
        if ($akpd->jenis !== self::BELANJA) {
            $spd = collect();
        }
        $realisasi = $akpd->jenis === 'pendapatan' ? DB::table('sts_rincian as r')->join('sts as t', 't.id', '=', 'r.id_sts')
            ->join('unit as u', 'u.id', '=', 't.id_unit')
            ->where('t.tahun_anggaran', $akpd->tahun_anggaran)->where('t.jenis', 'PENDAPATAN')->where('t.status', 'diterima_bud')->whereNull('t.deleted_at')
            ->where(fn ($q) => $q->where('u.id', $akpd->id_unit)->orWhere('u.id_induk', $akpd->id_unit))
            ->groupBy(DB::raw('MONTH(t.tanggal_terima)'))->selectRaw('MONTH(t.tanggal_terima) AS bulan, SUM(r.nilai) AS nilai')->pluck('nilai', 'bulan') : collect();

        $hasil = [];
        $kum = '0.00';
        $kumSpd = '0.00';
        $kumReal = '0.00';
        foreach (array_keys(self::BULAN) as $b) {
            $kum = bcadd($kum, self::uang($isi[$b] ?? 0), 2);
            $adaSpd = isset($spd[$b]);
            $kumSpd = bcadd($kumSpd, self::uang($spd[$b] ?? 0), 2);
            $kumReal = bcadd($kumReal, self::uang($realisasi[$b] ?? 0), 2);
            $hasil[$b] = ['rak' => self::uang($rak[$b] ?? 0), 'akpd' => self::uang($isi[$b] ?? 0), 'kumulatif' => $kum, 'spd' => $adaSpd ? $kumSpd : null,
                'realisasi' => self::uang($realisasi[$b] ?? 0), 'realisasi_kumulatif' => $kumReal];
        }

        return $hasil;
    }

    public function bolehUbah(Akpd $akpd): bool
    {
        return $this->workflow->bolehDiubah($akpd);
    }

    /**
     * Simpan nilai per bulan rincian; rincian yang dikirim wajib Σ = anggaran rincian DPA.
     *
     * @param  array<int|string, array<int|string, numeric-string|int|float|null>>  $nilai  id_dpa_rincian => [bulan => nilai]
     */
    public function simpan(Akpd $akpd, array $nilai): int
    {
        return DB::transaction(function () use ($akpd, $nilai) {
            $akpd = $this->kunci($akpd);
            $rincian = $this->rincianSkpd($akpd)->whereIn('r.id', array_map('intval', array_keys($nilai)))
                ->get(['r.id', 'r.uraian', 'r.total_harga'])->keyBy('id');
            $masalah = [];

            foreach ($nilai as $id => $bulan) {
                $r = $rincian->get((int) $id) ?? throw new AturanBisnisException("Rincian tidak termasuk DPA {$akpd->jenis} SKPD pada AKPD ini.");
                $baris = [];
                foreach (array_keys(self::BULAN) as $b) {
                    $v = self::uang(($bulan[$b] ?? $bulan[(string) $b] ?? '0') ?: '0');
                    if (bccomp($v, '0', 2) < 0) {
                        throw new AturanBisnisException("Nilai AKPD \"{$r->uraian}\" tidak boleh negatif.");
                    }
                    $baris[$b] = $v;
                }
                $jumlah = array_reduce($baris, fn ($a, $v) => bcadd($a, $v, 2), '0.00');
                if (bccomp($jumlah, (string) $r->total_harga, 2) !== 0) {
                    $masalah[] = sprintf('%s: AKPD %s, anggaran %s', $r->uraian, self::rp($jumlah), self::rp($r->total_harga));

                    continue;
                }
                $this->tulis($akpd, (int) $r->id, $baris);
            }

            if ($masalah) {
                throw new AturanBisnisException('Jumlah AKPD tiap rincian harus sama dengan anggaran DPA: '.implode('; ', $masalah).'.');
            }
            $this->pastikanSpd($akpd);

            return count($nilai);
        });
    }

    /**
     * Bagi rata ke bulan pelaksanaan, nilai lama ditimpa. Belanja: rincian satu sub kegiatan (wajib) atau rincian tertentu
     * di dalamnya; pendapatan: seluruh rincian atau rincian tertentu, Januari–Desember.
     *
     * @param  array<int, int>|null  $ids  id_dpa_rincian
     */
    public function bagiRata(Akpd $akpd, ?int $idSubKegBl, ?array $ids = null): int
    {
        return DB::transaction(function () use ($akpd, $idSubKegBl, $ids) {
            $akpd = $this->kunci($akpd);
            if ($akpd->jenis !== self::BELANJA) {
                $daftar = $this->rincianSkpd($akpd)->when($ids !== null, fn ($q) => $q->whereIn('r.id', $ids ?: [0]))->get(['r.id', 'r.total_harga']);
                if ($daftar->isEmpty()) {
                    throw new AturanBisnisException("Rincian tidak termasuk DPA {$akpd->jenis} SKPD pada AKPD ini.");
                }
                foreach ($daftar as $r) {
                    $this->tulis($akpd, (int) $r->id, RakService::rata((string) $r->total_harga, 1, 12));
                }
                $this->pastikanSpd($akpd);

                return $daftar->count();
            }
            if ($idSubKegBl === null) {
                throw new AturanBisnisException('Pilih sub kegiatan yang dibagi rata.');
            }
            $daftar = $this->rincianSkpd($akpd)->where('d.id_sub_keg_bl', $idSubKegBl)
                ->join('sub_keg_bl as s', 's.id', '=', 'd.id_sub_keg_bl')
                ->when($ids !== null, fn ($q) => $q->whereIn('r.id', $ids ?: [0]))
                ->get(['r.id', 'r.total_harga', 's.waktu_pelaksanaan_start', 's.waktu_pelaksanaan_finish']);
            if ($daftar->isEmpty()) {
                throw new AturanBisnisException('Sub kegiatan tidak termasuk DPA belanja SKPD pada AKPD ini.');
            }
            foreach ($daftar as $r) {
                $this->tulis($akpd, (int) $r->id, RakService::rata((string) $r->total_harga, $r->waktu_pelaksanaan_start, $r->waktu_pelaksanaan_finish));
            }
            $this->pastikanSpd($akpd);

            return $daftar->count();
        });
    }

    /**
     * Masalah AKPD: rincian yang Σ AKPD ≠ anggaran, dan baris SPD terbit yang melebihi AKPD kumulatif.
     *
     * @return array{rincian: array<int, string>, spd: array<int, string>, jumlah_rincian: int}
     */
    public function masalah(Akpd $akpd): array
    {
        $isi = DB::table('akpd_rincian')->where('id_akpd', $akpd->id)->groupBy('id_dpa_rincian')->selectRaw('id_dpa_rincian, SUM(nilai) AS nilai');
        $selisih = $this->rincianSkpd($akpd)->leftJoinSub($isi, 'isi', 'isi.id_dpa_rincian', '=', 'r.id')
            ->whereRaw('COALESCE(isi.nilai, 0) <> r.total_harga')->orderBy('r.id')
            ->get(['r.uraian', 'r.total_harga', DB::raw('COALESCE(isi.nilai, 0) AS akpd')]);

        return [
            'rincian' => $selisih->take(50)->map(fn ($r) => sprintf('%s: AKPD %s, anggaran %s', $r->uraian, self::rp($r->akpd), self::rp($r->total_harga)))->all(),
            'jumlah_rincian' => $selisih->count(),
            'spd' => $this->cekSpd($akpd),
        ];
    }

    /**
     * Baris SPD terbit (diajukan/diotorisasi/dikunci) yang SPD kumulatifnya melebihi AKPD kumulatif s.d. akhir periode,
     * dihitung pada level kebijakan SPD TA. Kosong bila belum ada kebijakan / SPD.
     *
     * @return array<int, string>
     */
    public function cekSpd(Akpd $akpd): array
    {
        if ($akpd->jenis === self::PEMBIAYAAN) {
            return $this->cekSpdPembiayaan($akpd);
        }
        if ($akpd->jenis !== self::BELANJA) {
            return [];
        }
        $kebijakan = app(KebijakanSpdService::class)->kebijakan($akpd->tahun_anggaran);
        if ($kebijakan === null) {
            return [];
        }
        $level = KebijakanSpdService::level($kebijakan->penerbitanSpd);

        $spd = DB::table('spd_rincian as r')->join('spd as p', 'p.id', '=', 'r.id_spd')
            ->leftJoin('sub_keg_bl as s', 's.id', '=', 'r.id_sub_keg_bl')
            ->where('p.id_unit', $akpd->id_unit)->where('p.tahun_anggaran', $akpd->tahun_anggaran)
            ->whereIn('p.status', self::SPD_TERBIT)->whereNull('p.deleted_at')->where('r.level', $level)
            ->get(['r.*', 'p.periode_bulan_akhir', 's.id_unit as s_unit', 's.id_sub_kegiatan as s_sub']);
        if ($spd->isEmpty()) {
            return [];
        }

        // AKPD per kunci per bulan + label kunci
        $akpdBulan = [];
        $label = [];
        $rows = $this->rincianSkpd($akpd)
            ->join('akpd_rincian as k', fn ($j) => $j->on('k.id_dpa_rincian', '=', 'r.id')->where('k.id_akpd', '=', $akpd->id))
            ->join('sub_keg_bl as s', 's.id', '=', 'd.id_sub_keg_bl')
            ->join('sub_kegiatan as sk', 'sk.id', '=', 's.id_sub_kegiatan')
            ->join('kegiatan as kg', 'kg.id', '=', 'sk.id_kegiatan')
            ->join('program as pg', 'pg.id', '=', 'kg.id_program')
            ->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->groupBy('s.id_unit', 's.id_sub_kegiatan', 'r.id_akun', 'kg.id', 'pg.id', 'k.bulan', 'sk.kode_lengkap', 'a.kode_akun', 'kg.kode_kegiatan', 'pg.kode_program')
            ->selectRaw('s.id_unit, s.id_sub_kegiatan, r.id_akun, kg.id AS id_kegiatan, pg.id AS id_program, k.bulan, SUM(k.nilai) AS nilai,
                sk.kode_lengkap, a.kode_akun, kg.kode_kegiatan, pg.kode_program')->get();
        foreach ($rows as $r) {
            $kunci = SpdService::kunci($level, $r);
            $akpdBulan[$kunci][$r->bulan] = bcadd($akpdBulan[$kunci][$r->bulan] ?? '0', (string) $r->nilai, 2);
            $label[$kunci] = match ($level) {
                'unit' => 'SKPD', 'program' => $r->kode_program, 'kegiatan' => $r->kode_kegiatan,
                'sub_kegiatan' => $r->kode_lengkap, 'rekening' => $r->kode_lengkap.' · '.$r->kode_akun,
            };
        }

        $spdBulan = [];
        foreach ($spd as $r) {
            $kunci = SpdService::kunciRincian($level, $r, $akpd->id_unit);
            $spdBulan[$kunci][$r->periode_bulan_akhir] = bcadd($spdBulan[$kunci][$r->periode_bulan_akhir] ?? '0', (string) $r->nilai, 2);
        }

        $masalah = [];
        foreach ($spdBulan as $kunci => $perBulan) {
            ksort($perBulan);
            foreach ($perBulan as $akhir => $_) {
                $kumSpd = array_reduce(array_filter($perBulan, fn ($b) => $b <= $akhir, ARRAY_FILTER_USE_KEY), fn ($a, $v) => bcadd($a, $v, 2), '0');
                $kumAkpd = array_reduce(array_filter($akpdBulan[$kunci] ?? [], fn ($b) => $b <= $akhir, ARRAY_FILTER_USE_KEY), fn ($a, $v) => bcadd($a, $v, 2), '0');
                if (bccomp($kumSpd, $kumAkpd, 2) > 0) {
                    $masalah[] = sprintf('%s: SPD kumulatif s.d. %s %s melebihi AKPD kumulatif %s', $label[$kunci] ?? 'baris di luar DPA',
                        self::BULAN[$akhir], self::rp($kumSpd), self::rp($kumAkpd));
                }
            }
        }

        return $masalah;
    }

    /**
     * Rekening pengeluaran pembiayaan (6.2): SPD pembiayaan terbit kumulatif per akun s.d. akhir tiap periode tidak boleh
     * melebihi AKPD kumulatif akun itu.
     *
     * @return array<int, string>
     */
    private function cekSpdPembiayaan(Akpd $akpd): array
    {
        $spd = DB::table('spd_rincian as r')->join('spd as p', 'p.id', '=', 'r.id_spd')->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->where('p.id_unit', $akpd->id_unit)->where('p.tahun_anggaran', $akpd->tahun_anggaran)
            ->whereIn('p.status', self::SPD_TERBIT)->whereNull('p.deleted_at')->where('r.level', 'pembiayaan')
            ->groupBy('r.id_akun', 'a.kode_akun', 'a.nama_akun', 'p.periode_bulan_akhir')
            ->selectRaw('r.id_akun, a.kode_akun, a.nama_akun, p.periode_bulan_akhir AS bulan, SUM(r.nilai) AS nilai')->get();
        if ($spd->isEmpty()) {
            return [];
        }
        $isi = $this->rincianSkpd($akpd)
            ->join('akpd_rincian as k', fn ($j) => $j->on('k.id_dpa_rincian', '=', 'r.id')->where('k.id_akpd', '=', $akpd->id))
            ->whereIn('r.id_akun', $spd->pluck('id_akun')->unique())
            ->groupBy('r.id_akun', 'k.bulan')->selectRaw('r.id_akun, k.bulan, SUM(k.nilai) AS nilai')->get()->groupBy('id_akun');

        $masalah = [];
        foreach ($spd->groupBy('id_akun') as $idAkun => $baris) {
            $akpdBulan = ($isi[$idAkun] ?? collect())->pluck('nilai', 'bulan')->all();
            foreach ($baris->sortBy('bulan') as $b) {
                $kumSpd = $baris->where('bulan', '<=', $b->bulan)->reduce(fn ($a, $x) => bcadd($a, (string) $x->nilai, 2), '0');
                $kumAkpd = array_reduce(array_filter($akpdBulan, fn ($m) => $m <= $b->bulan, ARRAY_FILTER_USE_KEY), fn ($a, $v) => bcadd($a, (string) $v, 2), '0');
                if (bccomp($kumSpd, $kumAkpd, 2) > 0) {
                    $masalah[] = sprintf('%s %s: SPD kumulatif s.d. %s %s melebihi AKPD kumulatif %s', $b->kode_akun, $b->nama_akun,
                        self::BULAN[$b->bulan], self::rp($kumSpd), self::rp($kumAkpd));
                }
            }
        }

        return $masalah;
    }

    /**
     * Posisi per bulan AKPD pembiayaan, dipisah penerimaan (6.1), pengeluaran (6.2) dan netto (penerimaan − pengeluaran),
     * untuk AKPD maupun realisasi; plus SPD pembiayaan terbit kumulatif (pengeluaran) pada bulan akhir periodenya.
     * Kunci akpd/kumulatif/realisasi/realisasi_kumulatif berisi angka netto.
     *
     * @return array<int, array<string, string|null>>
     */
    private function bulananPembiayaan(Akpd $akpd): array
    {
        $perKelompok = $this->rincianSkpd($akpd)->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->join('akpd_rincian as k', fn ($j) => $j->on('k.id_dpa_rincian', '=', 'r.id')->where('k.id_akpd', '=', $akpd->id))
            ->groupBy('k.bulan', DB::raw("a.kode_akun LIKE '6.1%'"))
            ->selectRaw("k.bulan, a.kode_akun LIKE '6.1%' AS terima, SUM(k.nilai) AS nilai")->get();
        $akpdTerima = $perKelompok->where('terima', 1)->pluck('nilai', 'bulan');
        $akpdKeluar = $perKelompok->where('terima', 0)->pluck('nilai', 'bulan');
        $real = $this->realisasiPembiayaan($akpd);
        $spd = DB::table('spd_rincian as r')->join('spd as p', 'p.id', '=', 'r.id_spd')
            ->where('p.id_unit', $akpd->id_unit)->where('p.tahun_anggaran', $akpd->tahun_anggaran)->whereIn('p.status', self::SPD_TERBIT)->whereNull('p.deleted_at')
            ->where('r.level', 'pembiayaan')
            ->groupBy('p.periode_bulan_akhir')->selectRaw('p.periode_bulan_akhir AS bulan, SUM(r.nilai) AS nilai')->pluck('nilai', 'bulan');

        $hasil = [];
        $kum = ['akpd_terima' => '0.00', 'akpd_keluar' => '0.00', 'realisasi_terima' => '0.00', 'realisasi_keluar' => '0.00', 'spd' => '0.00'];
        foreach (array_keys(self::BULAN) as $b) {
            $x = [
                'akpd_terima' => self::uang($akpdTerima[$b] ?? 0), 'akpd_keluar' => self::uang($akpdKeluar[$b] ?? 0),
                'realisasi_terima' => $real['terima'][$b], 'realisasi_keluar' => $real['keluar'][$b],
            ];
            foreach (['akpd_terima', 'akpd_keluar', 'realisasi_terima', 'realisasi_keluar'] as $k) {
                $kum[$k] = bcadd($kum[$k], $x[$k], 2);
                $x[$k.'_kumulatif'] = $kum[$k];
            }
            $adaSpd = isset($spd[$b]);
            $kum['spd'] = bcadd($kum['spd'], self::uang($spd[$b] ?? 0), 2);
            $x['spd'] = $adaSpd ? $kum['spd'] : null;
            $x['akpd'] = bcsub($x['akpd_terima'], $x['akpd_keluar'], 2);
            $x['kumulatif'] = bcsub($x['akpd_terima_kumulatif'], $x['akpd_keluar_kumulatif'], 2);
            $x['realisasi'] = bcsub($x['realisasi_terima'], $x['realisasi_keluar'], 2);
            $x['realisasi_kumulatif'] = bcsub($x['realisasi_terima_kumulatif'], $x['realisasi_keluar_kumulatif'], 2);
            $x['rak'] = '0.00';
            $hasil[$b] = $x;
        }

        return $hasil;
    }

    /**
     * Realisasi pembiayaan SKPD per bulan: penerimaan disahkan (tanggal terima) dan SP2D LS Pembiayaan sah (tanggal SP2D).
     *
     * @return array{terima: array<int, string>, keluar: array<int, string>}
     */
    private function realisasiPembiayaan(Akpd $akpd): array
    {
        $skpd = fn ($q) => $q->where('u.id', $akpd->id_unit)->orWhere('u.id_induk', $akpd->id_unit);
        $terima = DB::table('penerimaan_pembiayaan as t')->join('unit as u', 'u.id', '=', 't.id_unit')
            ->where('t.tahun_anggaran', $akpd->tahun_anggaran)->where('t.status', 'disahkan')->whereNull('t.deleted_at')->where($skpd)
            ->groupBy(DB::raw('MONTH(t.tanggal)'))->selectRaw('MONTH(t.tanggal) AS bulan, SUM(t.nilai) AS nilai')->pluck('nilai', 'bulan');
        $keluar = DB::table('sp2d')->join('spm', 'spm.id', '=', 'sp2d.id_spm')->join('unit as u', 'u.id', '=', 'spm.id_unit')
            ->where('sp2d.tahun_anggaran', $akpd->tahun_anggaran)->where('spm.jenis', 'LS_PEMBIAYAAN')->whereIn('sp2d.status', SisaPaguService::SP2D_SAH)
            ->whereNull('sp2d.deleted_at')->where($skpd)
            ->groupBy(DB::raw('MONTH(sp2d.tanggal_sp2d)'))->selectRaw('MONTH(sp2d.tanggal_sp2d) AS bulan, SUM(sp2d.nilai_brutto) AS nilai')->pluck('nilai', 'bulan');

        $hasil = ['terima' => [], 'keluar' => []];
        foreach (array_keys(self::BULAN) as $b) {
            $hasil['terima'][$b] = self::uang($terima[$b] ?? 0);
            $hasil['keluar'][$b] = self::uang($keluar[$b] ?? 0);
        }

        return $hasil;
    }

    /** @return array<int, string> aksi alur yang tersedia bagi user (status & permission). */
    public function aksiTersedia(Akpd $akpd): array
    {
        return $this->workflow->aksiTersedia($akpd);
    }

    /** Jalankan aksi alur AKPD (kunci, buka-ulang, validasi, batal-validasi). */
    public function jalankan(Akpd $akpd, string $aksi, ?string $alasan = null): Akpd
    {
        if (! in_array($aksi, self::AKSI, true)) {
            throw new AturanBisnisException('Aksi AKPD tidak dikenal.');
        }

        return $this->workflow->jalankan($akpd, $aksi, $alasan, function (Akpd $a) use ($aksi) {
            if (in_array($aksi, ['kunci', 'validasi'], true)) {
                $this->pastikanLengkap($a);
            }
        });
    }

    /** Syarat kunci & validasi: jadwal masih DPA aktif, Σ AKPD tiap rincian = anggaran, tidak ada SPD terbit yang melebihi AKPD. */
    public function pastikanLengkap(Akpd $akpd): void
    {
        if ($this->jadwal($akpd->tahun_anggaran)?->id !== $akpd->id_jadwal) {
            throw new AturanBisnisException('Jadwal AKPD ini bukan lagi jadwal DPA aktif. Buka AKPD pada jadwal DPA aktif.');
        }
        $m = $this->masalah($akpd);
        if ($m['jumlah_rincian']) {
            throw new AturanBisnisException("Masih ada {$m['jumlah_rincian']} rincian yang Σ AKPD belum sama dengan anggaran DPA.");
        }
        if ($m['spd']) {
            throw new AturanBisnisException('AKPD lebih kecil dari SPD yang sudah terbit: '.implode('; ', array_slice($m['spd'], 0, 5)).'.');
        }
    }

    /**
     * Tambahkan rencana kas per bulan ke baris daftar(): AKPD bila sudah dibuka, selainnya RAK penetapan.
     *
     * @param  Collection<int, array<string, mixed>>  $baris
     * @return array{baris: Collection<int, array<string, mixed>>, total: array<int, string>}
     */
    public function perBulan(Collection $baris, int $tahun, string $jenis = self::BELANJA): array
    {
        $jadwal = $this->jadwal($tahun);
        if ($jadwal === null || $baris->isEmpty()) {
            return ['baris' => collect(), 'total' => array_fill_keys(array_keys(self::BULAN), '0.00')];
        }
        $rak = $this->dasar($jadwal->id, $jenis)->join('rak_rincian as k', 'k.id_rincian', '=', 'r.id_rincian_asal')
            ->whereIn(DB::raw('COALESCE(u.id_induk, u.id)'), $baris->pluck('id_unit'))
            ->groupBy(DB::raw('COALESCE(u.id_induk, u.id)'), 'k.bulan')
            ->selectRaw('COALESCE(u.id_induk, u.id) AS id_skpd, k.bulan, SUM(k.nilai) AS nilai')->get()
            ->groupBy('id_skpd')->map(fn ($c) => $c->pluck('nilai', 'bulan'));
        $akpd = DB::table('akpd_rincian')->whereIn('id_akpd', $baris->pluck('id_akpd')->filter())
            ->groupBy('id_akpd', 'bulan')->selectRaw('id_akpd, bulan, SUM(nilai) AS nilai')->get()
            ->groupBy('id_akpd')->map(fn ($c) => $c->pluck('nilai', 'bulan'));

        $total = array_fill_keys(array_keys(self::BULAN), '0.00');
        $hasil = $baris->map(function (array $b) use ($rak, $akpd, $jenis, &$total) {
            $sumber = $b['id_akpd'] ? ($akpd[$b['id_akpd']] ?? collect()) : ($rak[$b['id_unit']] ?? collect());
            $b['sumber'] = $b['id_akpd'] ? 'AKPD' : ($jenis === self::BELANJA ? 'RAK' : '–');
            $b['bulan'] = [];
            foreach (array_keys(self::BULAN) as $m) {
                $b['bulan'][$m] = self::uang($sumber[$m] ?? 0);
                $total[$m] = bcadd($total[$m], $b['bulan'][$m], 2);
            }
            $b['jumlah'] = array_reduce($b['bulan'], fn ($a, $v) => bcadd($a, $v, 2), '0.00');

            return $b;
        });

        return ['baris' => $hasil, 'total' => $total];
    }

    /** Selisih anggaran DPA − AKPD SKPD (untuk pesan setelah dibuka). */
    public function selisih(Akpd $akpd): string
    {
        $anggaran = $this->dasar($akpd->id_jadwal, $akpd->jenis)->where(fn ($q) => $q->where('u.id', $akpd->id_unit)->orWhere('u.id_induk', $akpd->id_unit))->sum('r.total_harga');

        return bcsub(self::uang($anggaran), self::uang($akpd->rincian()->sum('nilai')), 2);
    }

    /** Rincian DPA sah jenis AKPD milik SKPD AKPD (termasuk sub unit) pada jadwal AKPD. */
    private function rincianSkpd(Akpd $akpd): Builder
    {
        return $this->dasar($akpd->id_jadwal, $akpd->jenis)->where(fn ($q) => $q->where('u.id', $akpd->id_unit)->orWhere('u.id_induk', $akpd->id_unit));
    }

    private function kunci(Akpd $akpd): Akpd
    {
        $akpd = Akpd::query()->lockForUpdate()->findOrFail($akpd->id);
        $this->workflow->pastikanBolehDiubah($akpd);

        return $akpd;
    }

    private function pastikanSpd(Akpd $akpd): void
    {
        if ($m = $this->cekSpd($akpd)) {
            throw new AturanBisnisException('AKPD tidak boleh lebih kecil dari SPD yang sudah terbit: '.implode('; ', array_slice($m, 0, 5))
                .(count($m) > 5 ? ' (dan '.(count($m) - 5).' lainnya)' : '').'.');
        }
    }

    /** @param  array<int, string>  $baris  bulan => nilai */
    private function tulis(Akpd $akpd, int $idDpaRincian, array $baris): void
    {
        $q = DB::table('akpd_rincian')->where('id_akpd', $akpd->id)->where('id_dpa_rincian', $idDpaRincian);
        (clone $q)->whereIn('bulan', array_keys(array_filter($baris, fn ($v) => bccomp($v, '0', 2) === 0)) ?: [0])->delete();
        $sekarang = now();
        $isi = [];
        foreach ($baris as $b => $v) {
            if (bccomp($v, '0', 2) !== 0) {
                $isi[] = ['id_akpd' => $akpd->id, 'id_dpa_rincian' => $idDpaRincian, 'bulan' => $b, 'nilai' => $v, 'created_at' => $sekarang, 'updated_at' => $sekarang];
            }
        }
        if ($isi) {
            DB::table('akpd_rincian')->upsert($isi, ['id_akpd', 'id_dpa_rincian', 'bulan'], ['nilai', 'updated_at']);
        }
        Akpd::query()->whereKey($akpd->id)->update(['updated_at' => $sekarang, 'updated_by' => auth()->id()]);
    }

    private static function rp(mixed $v): string
    {
        return 'Rp '.number_format((float) $v, 2, ',', '.');
    }

    /** Rincian DPA sah jenis tertentu pada jadwal (alias d = dpa, r = dpa_rincian, u = unit dokumen DPA). */
    private function dasar(int $idJadwal, string $jenis = self::BELANJA): Builder
    {
        return DB::table('dpa as d')
            ->join('dpa_rincian as r', 'r.id_dpa', '=', 'd.id')
            ->join('unit as u', 'u.id', '=', 'd.id_unit')
            ->where('d.id_jadwal', $idJadwal)->where('d.jenis', $jenis)->whereIn('d.status', DpaService::STATUS_SAH)->whereNull('d.deleted_at');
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
