<?php

namespace App\Services\Penatausahaan;

use App\Services\Dpa\DpaService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12g: posisi pendapatan per rekening (akun) pendapatan unit pada DPA pendapatan SAH jadwal DPA aktif.
 *
 * Kunci realisasi = unit + akun: rka_pendapatan tidak membawa garis versi seperti id_rincian_akar, dan realisasi
 * pendapatan (LRA) memang dilaporkan per rekening, sehingga realisasi pada DPA murni tetap terbawa ke DPA perubahan.
 *
 *   anggaran     = Σ dpa_rincian.total_harga akun itu (DPA pendapatan sah unit, jadwal DPA aktif)
 *   tbp          = Σ rincian TBP diterbitkan (uang sudah diterima bendahara penerimaan)
 *   belum_setor  = Σ TBP diterbitkan yang belum masuk STS aktif (bukan dibatalkan)
 *   proses_setor = Σ STS pendapatan draft/diajukan/ditolak (belum diakui BUD)
 *   realisasi    = Σ STS pendapatan diterima BUD
 *   capaian      = realisasi ÷ anggaran (boleh > 100%: pendapatan tidak dibatasi anggaran)
 *
 * Opsi: tahun, per (Y-m-d: posisi per tanggal — TBP per tanggal TBP, STS diterima per tanggal terima),
 * kecuali_tbp (TBP yang sedang diubah tidak dihitung).
 */
class RealisasiPendapatanService
{
    public const STS_AKTIF = ['draft', 'diajukan', 'ditolak', 'diterima_bud'];

    public function __construct(private readonly SisaPaguService $sisaPagu) {}

    /**
     * @return Collection<int, array{id_akun: int, kode_akun: string, nama_akun: string, id_dpa_rincian: int, uraian: string,
     *   anggaran: string, tbp: string, belum_setor: string, proses_setor: string, realisasi: string, capaian: float}> diindeks id_akun
     */
    public function rekening(int $idUnit, array $opsi = []): Collection
    {
        $tahun = (int) ($opsi['tahun'] ?? session('tahun_anggaran', now()->year));
        $jadwal = $this->sisaPagu->jadwalDpaAktif($tahun);
        if ($jadwal === null) {
            return collect();
        }
        $per = $opsi['per'] ?? null;

        $dasar = DB::table('dpa_rincian as r')->join('dpa as d', 'd.id', '=', 'r.id_dpa')->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->where('d.id_jadwal', $jadwal->id)->where('d.jenis', 'pendapatan')->where('d.id_unit', $idUnit)
            ->whereIn('d.status', DpaService::STATUS_SAH)->whereNull('d.deleted_at')
            ->groupBy('r.id_akun', 'a.kode_akun', 'a.nama_akun')
            ->selectRaw('r.id_akun, a.kode_akun, a.nama_akun, MIN(r.id) AS id_dpa_rincian, MIN(r.uraian) AS uraian, SUM(r.total_harga) AS anggaran')
            ->orderBy('a.kode_akun')->get();
        if ($dasar->isEmpty()) {
            return collect();
        }

        $tbp = fn () => DB::table('tbp_rincian as tr')->join('tbp as t', 't.id', '=', 'tr.id_tbp')
            ->where('t.id_unit', $idUnit)->where('t.tahun_anggaran', $tahun)->where('t.status', 'diterbitkan')->whereNull('t.deleted_at')
            ->when($per, fn ($q) => $q->where('t.tanggal_tbp', '<=', $per))
            ->when($opsi['kecuali_tbp'] ?? null, fn ($q, $v) => $q->where('t.id', '!=', $v))
            ->groupBy('tr.id_akun');
        $diterbitkan = $tbp()->selectRaw('tr.id_akun, SUM(tr.nilai) AS n')->pluck('n', 'id_akun');
        $disetorAktif = DB::table('sts_rincian as sr')->join('sts as s', 's.id', '=', 'sr.id_sts')
            ->whereColumn('sr.id_tbp_rincian', 'tr.id')->whereIn('s.status', self::STS_AKTIF)->whereNull('s.deleted_at')
            ->when($per, fn ($q) => $q->where('s.tanggal_sts', '<=', $per));
        $belumSetor = $tbp()->whereNotExists($disetorAktif->select(DB::raw(1)))->selectRaw('tr.id_akun, SUM(tr.nilai) AS n')->pluck('n', 'id_akun');

        $sts = fn (array $status) => DB::table('sts_rincian as sr')->join('sts as s', 's.id', '=', 'sr.id_sts')
            ->where('s.id_unit', $idUnit)->where('s.tahun_anggaran', $tahun)->where('s.jenis', 'PENDAPATAN')->whereIn('s.status', $status)
            ->whereNull('s.deleted_at')->groupBy('sr.id_akun')->selectRaw('sr.id_akun, SUM(sr.nilai) AS n');
        $realisasi = $sts(['diterima_bud'])->when($per, fn ($q) => $q->where('s.tanggal_terima', '<=', $per))->pluck('n', 'id_akun');
        $proses = $sts(['draft', 'diajukan', 'ditolak'])->when($per, fn ($q) => $q->where('s.tanggal_sts', '<=', $per))->pluck('n', 'id_akun');

        $nilai = fn ($daftar, $akun) => bcadd((string) ($daftar[$akun] ?? '0'), '0', 2);

        return $dasar->mapWithKeys(function ($r) use ($diterbitkan, $belumSetor, $realisasi, $proses, $nilai) {
            $anggaran = bcadd((string) $r->anggaran, '0', 2);
            $real = $nilai($realisasi, $r->id_akun);

            return [(int) $r->id_akun => [
                'id_akun' => (int) $r->id_akun, 'kode_akun' => $r->kode_akun, 'nama_akun' => $r->nama_akun,
                'id_dpa_rincian' => (int) $r->id_dpa_rincian, 'uraian' => $r->uraian, 'anggaran' => $anggaran,
                'tbp' => $nilai($diterbitkan, $r->id_akun), 'belum_setor' => $nilai($belumSetor, $r->id_akun),
                'proses_setor' => $nilai($proses, $r->id_akun), 'realisasi' => $real,
                'capaian' => bccomp($anggaran, '0', 2) > 0 ? round((float) bcdiv(bcmul($real, '100', 4), $anggaran, 4), 2) : 0.0,
            ]];
        });
    }
}
