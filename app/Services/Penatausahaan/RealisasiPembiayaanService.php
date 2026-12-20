<?php

namespace App\Services\Penatausahaan;

use App\Services\Dpa\DpaService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12h: posisi anggaran & realisasi pembiayaan per unit + rekening (kunci unit + akun, sehingga realisasi
 * berlanjut lintas versi DPA, sama dengan pendapatan).
 *
 *  - anggaran: Σ rincian DPA pembiayaan sah pada jadwal DPA aktif
 *  - penerimaan (6.1): realisasi = penerimaan_pembiayaan disahkan (tanggal ≤ per); proses = draft/diajukan/ditolak
 */
class RealisasiPembiayaanService
{
    public const PROSES = ['draft', 'diajukan', 'ditolak'];

    public function __construct(private readonly SisaPaguService $sisaPagu) {}

    /**
     * Rekening DPA pembiayaan sah pada jadwal DPA aktif, diindeks "id_unit-id_akun".
     *
     * @param  array{tahun?: int, per?: string, unit?: array<int, int>|null, kelompok?: string|null, kecuali?: int|null}  $opsi
     *                                                                                                                        kelompok '6.1' (penerimaan) / '6.2' (pengeluaran) / null semua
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
            ->groupBy('d.id_unit', 'u.kode_unit', 'u.nama_unit', 'a.id', 'a.kode_akun', 'a.nama_akun')
            ->orderBy('u.kode_unit')->orderBy('a.kode_akun')
            ->selectRaw('d.id_unit, u.kode_unit, u.nama_unit, a.id AS id_akun, a.kode_akun, a.nama_akun, MIN(r.id) AS id_dpa_rincian,
                MIN(r.uraian) AS uraian, SUM(r.total_harga) AS anggaran')
            ->get();

        $terima = DB::table('penerimaan_pembiayaan')->where('tahun_anggaran', $tahun)->whereNull('deleted_at')
            ->when($opsi['kecuali'] ?? null, fn ($q, $v) => $q->where('id', '!=', $v))
            ->groupBy('id_unit', 'id_akun')
            ->selectRaw("id_unit, id_akun,
                SUM(CASE WHEN status = 'disahkan'".($per ? ' AND tanggal <= ?' : '').' THEN nilai ELSE 0 END) AS realisasi,
                SUM(CASE WHEN status IN (\''.implode("','", self::PROSES).'\') THEN nilai ELSE 0 END) AS proses', $per ? [$per] : [])
            ->get()->keyBy(fn ($r) => $r->id_unit.'-'.$r->id_akun);

        return $baris->mapWithKeys(function ($r) use ($terima) {
            $k = $r->id_unit.'-'.$r->id_akun;
            $t = $terima[$k] ?? null;
            $realisasi = bcadd((string) ($t->realisasi ?? 0), '0', 2);
            $anggaran = bcadd((string) $r->anggaran, '0', 2);

            return [$k => [
                'id_unit' => (int) $r->id_unit, 'kode_unit' => $r->kode_unit, 'nama_unit' => $r->nama_unit,
                'id_akun' => (int) $r->id_akun, 'kode_akun' => $r->kode_akun, 'nama_akun' => $r->nama_akun,
                'id_dpa_rincian' => (int) $r->id_dpa_rincian, 'uraian' => $r->uraian, 'anggaran' => $anggaran,
                'realisasi' => $realisasi, 'proses' => bcadd((string) ($t->proses ?? 0), '0', 2),
                'sisa' => bcsub($anggaran, $realisasi, 2),
            ]];
        });
    }
}
