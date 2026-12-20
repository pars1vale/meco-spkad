<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penjadwalan\Jadwal;
use App\Services\Dpa\DpaService;
use App\Services\Spd\KebijakanSpdService;
use App\Services\Spd\SpdService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12a: posisi pagu per rincian DPA belanja (F03 pilih rincian, validasi SPP/SPJ 12b/12e, monitoring F15).
 *
 * Basis: rincian DPA belanja SAH (disahkan BUD/dikunci) pada jadwal DPA aktif TA. Pemakaian dihitung per
 * id_rincian_akar (garis versi rincian), sehingga realisasi pada DPA murni tetap terbawa ke DPA pergeseran/perubahan.
 *
 *   pagu         = dpa_rincian.total_harga (DPA aktif)
 *   realisasi    = LS: Σ spp_rincian SPP LS yang SP2D-nya terbit/cair
 *                  + UP/GU/TU: Σ spj_rincian SPJ disahkan PPK-SKPD
 *                  − contra pos: Σ sts_rincian STS CONTRA_POS diterima BUD (pengembalian belanja, langkah 12g4)
 *   outstanding  = SPP LS bukan dibatalkan yang belum ber-SP2D terbit/cair
 *                  + SPJ yang belum disahkan (draft/diajukan/ditolak)
 *   sisa         = pagu − realisasi − outstanding
 *
 * SPP UP/GU/TU tidak mengurangi pagu (perpindahan kas ke bendahara); pagunya terserap lewat SPJ.
 *
 * Posisi SPD (per SKPD induk, pada level kebijakan SPD TA): SPD kumulatif sah (diotorisasi/dikunci) per kunci
 * baris SPD dikurangi pemakaian (realisasi + outstanding) seluruh rincian SKPD yang jatuh pada kunci yang sama.
 *   tersedia = max(0, min(sisa pagu, sisa SPD))
 *
 * Opsi: tahun, per (Y-m-d: posisi per tanggal), kecuali_spp / kecuali_spj (dokumen yang sedang diubah tidak
 * dihitung outstanding), q (cari), sub_kegiatan (id nomenklatur), semua_sub_unit (SKPD + sub unitnya).
 */
class SisaPaguService
{
    public const JENIS_LS = ['LS_GAJI', 'LS_BARJAS', 'LS_LAINNYA'];

    public const SP2D_SAH = ['diterbitkan', 'dicairkan'];

    public function __construct(private readonly KebijakanSpdService $kebijakan) {}

    public function jadwalDpaAktif(int $tahun): ?Jadwal
    {
        return Jadwal::query()->where('tahun_anggaran', $tahun)->where('is_dpa_aktif', true)->first();
    }

    /**
     * Baris posisi pagu rincian DPA unit (atau SKPD + sub unit bila semua_sub_unit).
     *
     * @return Collection<int, array<string, mixed>> diindeks id_dpa_rincian
     */
    public function rincian(int $idUnit, array $opsi = []): Collection
    {
        $tahun = (int) ($opsi['tahun'] ?? session('tahun_anggaran', now()->year));
        $jadwal = $this->jadwalDpaAktif($tahun);
        $unit = Unit::query()->where('tahun_anggaran', $tahun)->find($idUnit);
        if ($jadwal === null || $unit === null) {
            return collect();
        }

        $skpd = (int) ($unit->id_induk ?? $unit->id);
        $unitSkpd = Unit::query()->where('id', $skpd)->orWhere('id_induk', $skpd)->pluck('id')->all();
        $per = $opsi['per'] ?? null;

        $baris = $this->dasar($jadwal->id, $unitSkpd)->get();
        if ($baris->isEmpty()) {
            return collect();
        }

        $realLs = $this->realisasiLs($tahun, $unitSkpd, $per);
        $realSpj = $this->realisasiSpj($tahun, $unitSkpd, $per);
        $contra = $this->contraPos($tahun, $unitSkpd, $per);
        $outLs = $this->outstandingLs($tahun, $unitSkpd, $per, $opsi['kecuali_spp'] ?? null);
        $outSpj = $this->outstandingSpj($tahun, $unitSkpd, $per, $opsi['kecuali_spj'] ?? null);

        $k = $this->kebijakan->kebijakan($tahun);
        $level = $k ? KebijakanSpdService::level($k->penerbitanSpd) : null;
        $spd = $level ? $this->spdKumulatif($tahun, $skpd, $level, $per) : [];

        $hasil = $baris->mapWithKeys(function ($r) use ($realLs, $realSpj, $contra, $outLs, $outSpj, $level) {
            $akar = $r->id_rincian_akar;
            $realisasi = bcsub(bcadd($realLs[$akar] ?? '0', $realSpj[$akar] ?? '0', 2), $contra[$akar] ?? '0', 2);
            $outstanding = bcadd($outLs[$akar] ?? '0', $outSpj[$akar] ?? '0', 2);
            $pagu = (string) $r->pagu;

            return [$r->id => [
                'id' => (int) $r->id,
                'id_rincian_akar' => (int) $akar,
                'id_unit' => (int) $r->id_unit,
                'kode_unit' => $r->kode_unit,
                'nama_unit' => $r->nama_unit,
                'id_sub_kegiatan' => (int) $r->id_sub_kegiatan,
                'kode_sub_kegiatan' => $r->kode_lengkap,
                'nama_sub_kegiatan' => $r->nama_sub_kegiatan,
                'id_akun' => (int) $r->id_akun,
                'kode_akun' => $r->kode_akun,
                'nama_akun' => $r->nama_akun,
                'uraian' => $r->uraian,
                'spesifikasi' => $r->spesifikasi,
                'sumber_dana' => $r->nama_dana,
                'pagu' => bcadd($pagu, '0', 2),
                'realisasi_ls' => bcadd($realLs[$akar] ?? '0', '0', 2),
                'realisasi_spj' => bcadd($realSpj[$akar] ?? '0', '0', 2),
                'contra_pos' => bcadd($contra[$akar] ?? '0', '0', 2),
                'realisasi' => $realisasi,
                'outstanding' => $outstanding,
                'sisa' => bcsub(bcsub($pagu, $realisasi, 2), $outstanding, 2),
                'kunci_spd' => $level ? SpdService::kunci($level, $r) : null,
            ]];
        });

        // posisi SPD: pemakaian dijumlah per kunci atas seluruh rincian SKPD
        $pakai = [];
        foreach ($hasil as $h) {
            if ($h['kunci_spd'] !== null) {
                $pakai[$h['kunci_spd']] = bcadd($pakai[$h['kunci_spd']] ?? '0', bcadd($h['realisasi'], $h['outstanding'], 2), 2);
            }
        }
        $hasil = $hasil->map(function (array $h) use ($spd, $pakai) {
            $kunci = $h['kunci_spd'];
            $h['spd'] = $kunci === null ? null : bcadd($spd[$kunci] ?? '0', '0', 2);
            $h['spd_terpakai'] = $kunci === null ? null : $pakai[$kunci];
            $h['sisa_spd'] = $kunci === null ? null : bcsub($h['spd'], $h['spd_terpakai'], 2);
            $batas = $h['sisa_spd'] === null ? '0' : (bccomp($h['sisa'], $h['sisa_spd'], 2) < 0 ? $h['sisa'] : $h['sisa_spd']);
            $h['tersedia'] = bccomp($batas, '0', 2) > 0 ? $batas : '0.00';

            return $h;
        });

        if (! ($opsi['semua_sub_unit'] ?? false)) {
            $hasil = $hasil->filter(fn ($h) => $h['id_unit'] === (int) $unit->id);
        }
        if ($sub = $opsi['sub_kegiatan'] ?? null) {
            $hasil = $hasil->filter(fn ($h) => $h['id_sub_kegiatan'] === (int) $sub);
        }
        if (($q = trim((string) ($opsi['q'] ?? ''))) !== '') {
            $q = mb_strtolower($q);
            $hasil = $hasil->filter(fn ($h) => str_contains(mb_strtolower($h['kode_sub_kegiatan'].' '.$h['nama_sub_kegiatan'].' '.$h['kode_akun'].' '
                .$h['nama_akun'].' '.$h['uraian'].' '.$h['spesifikasi']), $q));
        }

        return $hasil;
    }

    /**
     * Periksa nilai yang akan dibebankan ke rincian DPA unit: rincian harus ada di DPA aktif unit, nilai ≤ sisa pagu,
     * dan (bila cek_spd, untuk SPP) Σ nilai per kunci SPD ≤ sisa SPD. Dokumen yang sedang diubah dikecualikan lewat
     * kecuali_spp / kecuali_spj.
     *
     * @param  array<int|string, string|int|float>  $nilai  id_dpa_rincian => nilai
     * @return list<string> daftar masalah; kosong = lolos
     */
    public function periksa(int $idUnit, array $nilai, array $opsi = []): array
    {
        $baris = $this->rincian($idUnit, $opsi);
        $masalah = [];
        $perKunci = [];

        foreach ($nilai as $id => $v) {
            $v = bcadd((string) $v, '0', 2);
            $r = $baris->get((int) $id);
            if ($r === null) {
                $masalah[] = "Rincian DPA #$id tidak tersedia pada DPA aktif unit ini.";

                continue;
            }
            if (bccomp($v, $r['sisa'], 2) > 0) {
                $masalah[] = $this->nama($r).": nilai Rp {$this->rupiah($v)} melebihi sisa pagu Rp {$this->rupiah($r['sisa'])}.";
            }
            if ($r['kunci_spd'] !== null) {
                $perKunci[$r['kunci_spd']] = ['nilai' => bcadd($perKunci[$r['kunci_spd']]['nilai'] ?? '0', $v, 2), 'baris' => $r];
            }
        }

        if ($opsi['cek_spd'] ?? true) {
            if ($baris->isNotEmpty() && $baris->first()['kunci_spd'] === null) {
                $masalah[] = 'Kebijakan SPD TA ini belum diatur; belanja belum dapat dibebankan.';
            }
            foreach ($perKunci as $p) {
                if (bccomp($p['nilai'], $p['baris']['sisa_spd'], 2) > 0) {
                    $masalah[] = $this->nama($p['baris']).": nilai Rp {$this->rupiah($p['nilai'])} melebihi sisa SPD Rp {$this->rupiah($p['baris']['sisa_spd'])}"
                        ." (SPD kumulatif Rp {$this->rupiah($p['baris']['spd'])}).";
                }
            }
        }

        return $masalah;
    }

    /** Seperti periksa(), tetapi melempar masalah pertama. */
    public function pastikan(int $idUnit, array $nilai, array $opsi = []): void
    {
        if ($m = $this->periksa($idUnit, $nilai, $opsi)) {
            throw new AturanBisnisException($m[0].(count($m) > 1 ? ' (dan '.(count($m) - 1).' masalah lain)' : ''));
        }
    }

    // ------------------------------------------------------------------ query

    private function dasar(int $idJadwal, array $unitSkpd): \Illuminate\Database\Query\Builder
    {
        return DB::table('dpa as d')
            ->join('dpa_rincian as r', 'r.id_dpa', '=', 'd.id')
            ->join('sub_keg_bl as s', 's.id', '=', 'd.id_sub_keg_bl')
            ->join('unit as u', 'u.id', '=', 's.id_unit')
            ->join('sub_kegiatan as sk', 'sk.id', '=', 's.id_sub_kegiatan')
            ->join('kegiatan as kg', 'kg.id', '=', 'sk.id_kegiatan')
            ->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->leftJoin('sub_keg_bl_sumberdana as sbd', 'sbd.id', '=', 'r.id_sumberdana_subkeg')
            ->leftJoin('sumber_dana as sd', 'sd.id', '=', 'sbd.id_sumber_dana')
            ->where('d.id_jadwal', $idJadwal)->where('d.jenis', 'belanja')->whereIn('d.status', DpaService::STATUS_SAH)->whereNull('d.deleted_at')
            ->whereIn('s.id_unit', $unitSkpd)
            ->orderBy('u.kode_unit')->orderBy('sk.kode_lengkap')->orderBy('a.kode_akun')->orderBy('r.urutan')->orderBy('r.id')
            ->select(['r.id', DB::raw('COALESCE(r.id_rincian_akar, r.id_rincian_asal) AS id_rincian_akar'), 'r.id_akun', 'a.kode_akun', 'a.nama_akun',
                'r.uraian', 'r.spesifikasi', 'r.total_harga AS pagu', 's.id_unit', 'u.kode_unit', 'u.nama_unit', 's.id_sub_kegiatan',
                'sk.kode_lengkap', 'sk.nama_sub_kegiatan', 'kg.id AS id_kegiatan', 'kg.id_program', 'sd.nama_dana']);
    }

    /** @return array<int, string> id_rincian_akar => nilai */
    private function realisasiLs(int $tahun, array $unit, ?string $per): array
    {
        return DB::table('spp_rincian as sr')->join('spp as p', 'p.id', '=', 'sr.id_spp')
            ->where('p.tahun_anggaran', $tahun)->whereIn('p.id_unit', $unit)->whereIn('p.jenis', self::JENIS_LS)->whereNull('p.deleted_at')
            ->whereExists($this->sp2dSah($per))
            ->groupBy('sr.id_rincian_akar')->selectRaw('sr.id_rincian_akar AS k, SUM(sr.nilai) AS n')->pluck('n', 'k')->map(fn ($v) => (string) $v)->all();
    }

    /** @return array<int, string> */
    private function realisasiSpj(int $tahun, array $unit, ?string $per): array
    {
        return DB::table('spj_rincian as jr')->join('spj as j', 'j.id', '=', 'jr.id_spj')
            ->where('j.tahun_anggaran', $tahun)->whereIn('j.id_unit', $unit)->where('j.status', 'disahkan_ppk')->whereNull('j.deleted_at')
            ->when($per, fn ($q) => $q->where('j.tanggal_pengesahan', '<=', $per))
            ->groupBy('jr.id_rincian_akar')->selectRaw('jr.id_rincian_akar AS k, SUM(jr.nilai) AS n')->pluck('n', 'k')->map(fn ($v) => (string) $v)->all();
    }

    /** Pengembalian belanja (STS contra pos diterima BUD, s.d. tanggal terima $per). @return array<int, string> */
    private function contraPos(int $tahun, array $unit, ?string $per): array
    {
        return DB::table('sts_rincian as cr')->join('sts as c', 'c.id', '=', 'cr.id_sts')
            ->where('c.tahun_anggaran', $tahun)->whereIn('c.id_unit', $unit)->where('c.jenis', 'CONTRA_POS')->where('c.status', 'diterima_bud')
            ->whereNull('c.deleted_at')->when($per, fn ($q) => $q->where('c.tanggal_terima', '<=', $per))
            ->groupBy('cr.id_rincian_akar')->selectRaw('cr.id_rincian_akar AS k, SUM(cr.nilai) AS n')->pluck('n', 'k')->map(fn ($v) => (string) $v)->all();
    }

    /** @return array<int, string> */
    private function outstandingLs(int $tahun, array $unit, ?string $per, ?int $kecuali): array
    {
        return DB::table('spp_rincian as sr')->join('spp as p', 'p.id', '=', 'sr.id_spp')
            ->where('p.tahun_anggaran', $tahun)->whereIn('p.id_unit', $unit)->whereIn('p.jenis', self::JENIS_LS)->whereNull('p.deleted_at')
            ->where('p.status', '!=', 'dibatalkan')
            ->when($kecuali, fn ($q) => $q->where('p.id', '!=', $kecuali))
            ->when($per, fn ($q) => $q->where('p.tanggal_spp', '<=', $per))
            ->whereNotExists($this->sp2dSah($per))
            ->groupBy('sr.id_rincian_akar')->selectRaw('sr.id_rincian_akar AS k, SUM(sr.nilai) AS n')->pluck('n', 'k')->map(fn ($v) => (string) $v)->all();
    }

    /** @return array<int, string> */
    private function outstandingSpj(int $tahun, array $unit, ?string $per, ?int $kecuali): array
    {
        return DB::table('spj_rincian as jr')->join('spj as j', 'j.id', '=', 'jr.id_spj')
            ->where('j.tahun_anggaran', $tahun)->whereIn('j.id_unit', $unit)->whereNull('j.deleted_at')
            ->when($kecuali, fn ($q) => $q->where('j.id', '!=', $kecuali))
            ->when($per, fn ($q) => $q->where('j.periode_awal', '<=', $per)
                ->where(fn ($w) => $w->where('j.status', '!=', 'disahkan_ppk')->orWhere('j.tanggal_pengesahan', '>', $per)),
                fn ($q) => $q->where('j.status', '!=', 'disahkan_ppk'))
            ->groupBy('jr.id_rincian_akar')->selectRaw('jr.id_rincian_akar AS k, SUM(jr.nilai) AS n')->pluck('n', 'k')->map(fn ($v) => (string) $v)->all();
    }

    /** Subquery: SPP p sudah ber-SP2D terbit/cair (s.d. tanggal $per bila diisi). */
    private function sp2dSah(?string $per): \Closure
    {
        return fn ($q) => $q->selectRaw('1')->from('spm')->join('sp2d', 'sp2d.id_spm', '=', 'spm.id')
            ->whereColumn('spm.id_spp', 'p.id')->whereIn('sp2d.status', self::SP2D_SAH)->whereNull('sp2d.deleted_at')
            ->when($per, fn ($w) => $w->where('sp2d.tanggal_sp2d', '<=', $per));
    }

    /** SPD kumulatif sah SKPD per kunci baris level kebijakan. @return array<string, string> */
    private function spdKumulatif(int $tahun, int $skpd, string $level, ?string $per): array
    {
        $hasil = [];
        $rows = DB::table('spd_rincian as r')->join('spd as p', 'p.id', '=', 'r.id_spd')
            ->leftJoin('sub_keg_bl as s', 's.id', '=', 'r.id_sub_keg_bl')
            ->where('p.id_unit', $skpd)->where('p.tahun_anggaran', $tahun)->whereIn('p.status', SpdService::STATUS_SAH)->whereNull('p.deleted_at')
            ->where('r.level', $level)
            ->when($per, fn ($q) => $q->where('p.tanggal_otorisasi', '<=', $per))
            ->get(['r.*', 's.id_unit as s_unit', 's.id_sub_kegiatan as s_sub']);
        foreach ($rows as $r) {
            $k = SpdService::kunciRincian($level, $r, $skpd);
            $hasil[$k] = bcadd($hasil[$k] ?? '0', (string) $r->nilai, 2);
        }

        return $hasil;
    }

    private function nama(array $r): string
    {
        return $r['kode_sub_kegiatan'].' · '.$r['kode_akun'].' '.$r['uraian'];
    }

    private function rupiah(string $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
