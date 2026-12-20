<?php

namespace App\Services\Penatausahaan;

use App\Services\Dpa\DpaService;
use App\Services\Spd\SpdService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12h: posisi anggaran & realisasi pembiayaan per unit + rekening (kunci unit + akun, sehingga realisasi
 * berlanjut lintas versi DPA, sama dengan pendapatan).
 *
 *  - anggaran: Σ rincian DPA pembiayaan sah pada jadwal DPA aktif
 *  - penerimaan (6.1): realisasi = penerimaan_pembiayaan disahkan (tanggal ≤ per); proses = draft/diajukan/ditolak
 *  - pengeluaran (6.2): realisasi = rincian SPP LS_PEMBIAYAAN yang SP2D-nya terbit/cair (tanggal SP2D ≤ per);
 *                       proses = SPP LS_PEMBIAYAAN bukan dibatalkan yang belum ber-SP2D sah
 *  - sisa = anggaran − realisasi − proses (proses penerimaan tidak mengurangi sisa: penerimaan tidak dibatasi anggaran)
 *  - pengeluaran juga dibatasi SPD (langkah 12h4): spd = Σ spd_rincian level 'pembiayaan' SPD sah SKPD induk per akun;
 *    sisa_spd = spd − Σ (realisasi + proses) rekening SKPD itu; tersedia = max(0, min(sisa, sisa_spd))
 */
class RealisasiPembiayaanService
{
    public const PROSES = ['draft', 'diajukan', 'ditolak'];

    public const SPP = 'LS_PEMBIAYAAN';

    public function __construct(private readonly SisaPaguService $sisaPagu) {}

    /**
     * Rekening DPA pembiayaan sah pada jadwal DPA aktif, diindeks "id_unit-id_akun".
     *
     * Opsi: tahun, per (Y-m-d), unit (daftar id; null = semua), kelompok '6.1' (penerimaan) / '6.2' (pengeluaran) / null semua,
     * kecuali (penerimaan_pembiayaan yang sedang diubah), kecuali_spp (SPP yang sedang diubah).
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function rekening(array $opsi = []): Collection
    {
        $tahun = (int) ($opsi['tahun'] ?? session('tahun_anggaran', now()->year));
        $jadwal = $this->sisaPagu->jadwalDpaAktif($tahun);
        if ($jadwal === null) {
            return collect();
        }
        $per = $opsi['per'] ?? null;

        $baris = DB::table('dpa as d')->join('dpa_rincian as r', 'r.id_dpa', '=', 'd.id')
            ->join('akun as a', 'a.id', '=', 'r.id_akun')->join('unit as u', 'u.id', '=', 'd.id_unit')
            ->where('d.id_jadwal', $jadwal->id)->where('d.jenis', 'pembiayaan')->whereIn('d.status', DpaService::STATUS_SAH)->whereNull('d.deleted_at')
            ->when(isset($opsi['unit']), fn ($q) => $q->whereIn('d.id_unit', $opsi['unit'] ?: [0]))
            ->when($opsi['kelompok'] ?? null, fn ($q, $k) => $q->where('a.kode_akun', 'like', $k.'%'))
            ->groupBy('d.id_unit', 'u.id_induk', 'u.id', 'u.kode_unit', 'u.nama_unit', 'a.id', 'a.kode_akun', 'a.nama_akun')
            ->orderBy('u.kode_unit')->orderBy('a.kode_akun')
            ->selectRaw('d.id_unit, COALESCE(u.id_induk, u.id) AS id_skpd, u.kode_unit, u.nama_unit, a.id AS id_akun, a.kode_akun, a.nama_akun, MIN(r.id) AS id_dpa_rincian,
                MIN(r.uraian) AS uraian, SUM(r.total_harga) AS anggaran')
            ->get();

        $terima = DB::table('penerimaan_pembiayaan')->where('tahun_anggaran', $tahun)->whereNull('deleted_at')
            ->when($opsi['kecuali'] ?? null, fn ($q, $v) => $q->where('id', '!=', $v))
            ->groupBy('id_unit', 'id_akun')
            ->selectRaw("id_unit, id_akun,
                SUM(CASE WHEN status = 'disahkan'".($per ? ' AND tanggal <= ?' : '').' THEN nilai ELSE 0 END) AS realisasi,
                SUM(CASE WHEN status IN (\''.implode("','", self::PROSES).'\') THEN nilai ELSE 0 END) AS proses', $per ? [$per] : [])
            ->get()->keyBy(fn ($r) => $r->id_unit.'-'.$r->id_akun);
        $keluar = $this->pengeluaran($tahun, $per, $opsi['kecuali_spp'] ?? null);

        $hasil = $baris->mapWithKeys(function ($r) use ($terima, $keluar) {
            $k = $r->id_unit.'-'.$r->id_akun;
            $t = $terima[$k] ?? null;
            $e = $keluar[$k] ?? null;
            $penerimaan = str_starts_with($r->kode_akun, '6.1');
            $realisasi = bcadd((string) ($penerimaan ? ($t->realisasi ?? 0) : ($e->realisasi ?? 0)), '0', 2);
            $proses = bcadd((string) ($penerimaan ? ($t->proses ?? 0) : ($e->proses ?? 0)), '0', 2);
            $anggaran = bcadd((string) $r->anggaran, '0', 2);
            $sisa = bcsub($anggaran, $realisasi, 2);
            if (! $penerimaan) {
                $sisa = bcsub($sisa, $proses, 2);
            }

            return [$k => [
                'id_unit' => (int) $r->id_unit, 'kode_unit' => $r->kode_unit, 'nama_unit' => $r->nama_unit,
                'id_akun' => (int) $r->id_akun, 'kode_akun' => $r->kode_akun, 'nama_akun' => $r->nama_akun,
                'id_dpa_rincian' => (int) $r->id_dpa_rincian, 'uraian' => $r->uraian, 'anggaran' => $anggaran,
                'id_skpd' => (int) $r->id_skpd, 'penerimaan' => $penerimaan, 'realisasi' => $realisasi, 'proses' => $proses, 'sisa' => $sisa,
            ]];
        });

        // posisi SPD pengeluaran pembiayaan per SKPD-akun
        $pakai = [];
        foreach ($hasil as $h) {
            if (! $h['penerimaan']) {
                $k = $h['id_skpd'].'-'.$h['id_akun'];
                $pakai[$k] = bcadd($pakai[$k] ?? '0', bcadd($h['realisasi'], $h['proses'], 2), 2);
            }
        }
        $spd = $pakai ? $this->spd($tahun, $hasil->pluck('id_skpd')->unique()->all(), $per) : [];

        return $hasil->map(function (array $h) use ($pakai, $spd) {
            if ($h['penerimaan']) {
                return $h + ['spd' => null, 'sisa_spd' => null, 'tersedia' => '0.00'];
            }
            $k = $h['id_skpd'].'-'.$h['id_akun'];
            $h['spd'] = bcadd($spd[$k] ?? '0', '0', 2);
            $h['sisa_spd'] = bcsub($h['spd'], $pakai[$k], 2);
            $batas = bccomp($h['sisa'], $h['sisa_spd'], 2) < 0 ? $h['sisa'] : $h['sisa_spd'];
            $h['tersedia'] = bccomp($batas, '0', 2) > 0 ? $batas : '0.00';

            return $h;
        });
    }

    /** SPD kumulatif sah (level pembiayaan) per "id_skpd-id_akun". @return array<string, string> */
    private function spd(int $tahun, array $skpd, ?string $per): array
    {
        return DB::table('spd_rincian as r')->join('spd as p', 'p.id', '=', 'r.id_spd')
            ->where('p.tahun_anggaran', $tahun)->whereIn('p.id_unit', $skpd)->whereIn('p.status', SpdService::STATUS_SAH)->whereNull('p.deleted_at')
            ->where('r.level', 'pembiayaan')->when($per, fn ($q) => $q->where('p.tanggal_otorisasi', '<=', $per))
            ->groupBy('p.id_unit', 'r.id_akun')->selectRaw("CONCAT(p.id_unit, '-', r.id_akun) AS k, SUM(r.nilai) AS n")
            ->pluck('n', 'k')->map(fn ($v) => (string) $v)->all();
    }

    /** Pengeluaran pembiayaan per "id_unit-id_akun": realisasi (SP2D sah) & proses (SPP aktif belum ber-SP2D sah). */
    private function pengeluaran(int $tahun, ?string $per, ?int $kecualiSpp): Collection
    {
        $sah = fn ($q) => $q->selectRaw('1')->from('spm')->join('sp2d', 'sp2d.id_spm', '=', 'spm.id')
            ->whereColumn('spm.id_spp', 'p.id')->whereIn('sp2d.status', SisaPaguService::SP2D_SAH)->whereNull('sp2d.deleted_at')
            ->when($per, fn ($w) => $w->where('sp2d.tanggal_sp2d', '<=', $per));
        $dasar = fn () => DB::table('spp_rincian as sr')->join('spp as p', 'p.id', '=', 'sr.id_spp')
            ->where('p.tahun_anggaran', $tahun)->where('p.jenis', self::SPP)->whereNull('p.deleted_at')
            ->groupBy('p.id_unit', 'sr.id_akun')->selectRaw('p.id_unit, sr.id_akun, SUM(sr.nilai) AS n');

        $realisasi = $dasar()->whereExists($sah)->get()->keyBy(fn ($r) => $r->id_unit.'-'.$r->id_akun);
        $proses = $dasar()->where('p.status', '!=', 'dibatalkan')->whereNotExists($sah)
            ->when($kecualiSpp, fn ($q) => $q->where('p.id', '!=', $kecualiSpp))
            ->when($per, fn ($q) => $q->where('p.tanggal_spp', '<=', $per))
            ->get()->keyBy(fn ($r) => $r->id_unit.'-'.$r->id_akun);

        return $realisasi->keys()->merge($proses->keys())->unique()->mapWithKeys(fn ($k) => [$k => (object) [
            'realisasi' => (string) ($realisasi[$k]->n ?? 0), 'proses' => (string) ($proses[$k]->n ?? 0),
        ]]);
    }
}
