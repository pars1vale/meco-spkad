<?php

namespace App\Http\Controllers\Laporan;

use App\Http\Controllers\Controller;
use App\Models\Organisasi\Unit;
use App\Services\Laporan\LaporanAnggaranService;
use App\Services\Organisasi\UnitService;
use App\Services\Penganggaran\DashboardAnggaranService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Langkah 13d1: Laporan Anggaran — Rekap APBD. Filter lewat query string: jadwal, per, label, unit; format=csv untuk unduh
 * (CSV ber-BOM, pemisah titik koma, desimal koma: langsung terbuka rapi di Excel berlokal Indonesia).
 */
class LaporanAnggaranController extends Controller
{
    public function __invoke(Request $request): View|StreamedResponse
    {
        $f = $request->validate([
            'jadwal' => 'nullable|integer', 'per' => ['nullable', Rule::in(array_keys(LaporanAnggaranService::PER))],
            'label' => ['nullable', Rule::in(array_keys(LaporanAnggaranService::LABEL))], 'unit' => 'nullable|integer', 'format' => 'nullable|in:csv',
        ]);
        $user = $request->user();
        $tahun = (int) session('tahun_anggaran', now()->year);
        $dash = DashboardAnggaranService::untuk($user);
        $jadwal = $dash->jadwalAcuan($f['jadwal'] ?? null);

        $unit = isset($f['unit']) ? Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->find($f['unit']) : null;
        abort_if(isset($f['unit']) && $unit === null, 404, 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        $per = $f['per'] ?? 'skpd';
        $label = $f['label'] ?? 'prioritas';

        $svc = $jadwal ? LaporanAnggaranService::untuk($jadwal, $user, $unit?->id) : null;
        $data = [
            'f' => $f, 'per' => $per, 'label' => $label, 'jadwal' => $jadwal, 'daftarJadwal' => $dash->daftarJadwal(),
            'unitPilih' => $unit, 'unitLabel' => $unit ? app(UnitService::class)->label($unit) : null,
            'ringkasan' => $svc?->ringkasan(), 'rekap' => $svc?->rekap($per, $label),
        ];

        return ($f['format'] ?? null) === 'csv' && $svc ? $this->csv($data) : view('laporan.anggaran', $data);
    }

    private function csv(array $d): StreamedResponse
    {
        $angka = fn ($v) => number_format((float) $v, 2, ',', '');
        $judul = 'Rekap APBD per '.LaporanAnggaranService::PER[$d['per']].($d['per'] === 'label' ? ' – '.LaporanAnggaranService::LABEL[$d['label']] : '');
        $nama = 'rekap-apbd-'.$d['per'].($d['per'] === 'label' ? '-'.$d['label'] : '').'-'.$d['jadwal']->tahun_anggaran.'.csv';

        return response()->streamDownload(function () use ($d, $angka, $judul) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $tulis = fn (array $r) => fputcsv($out, $r, ';');
            $tulis([$judul]);
            $tulis(['Jadwal', $d['jadwal']->nama_jadwal]);
            $tulis(['Unit', $d['unitLabel'] ?? 'Semua unit dalam cakupan']);
            $tulis([]);
            foreach (['pendapatan' => 'Pendapatan', 'belanja' => 'Belanja', 'surplus' => 'Surplus/(Defisit)', 'penerimaan' => 'Penerimaan Pembiayaan',
                'pengeluaran' => 'Pengeluaran Pembiayaan', 'netto' => 'Pembiayaan Netto', 'silpa' => 'SiLPA'] as $k => $l) {
                $tulis([$l, $angka($d['ringkasan'][$k])]);
            }
            $tulis([]);
            $kolom = $d['rekap']['kolom'];
            $tulis(array_merge(['Level', 'Kode', 'Uraian', 'Sub Kegiatan'], array_values($kolom)));
            foreach ($d['rekap']['baris'] as $b) {
                $tulis(array_merge([$b['level'], $b['kode'], $b['nama'], $b['sub_kegiatan'] ?? ''], array_map(fn ($k) => $angka($b['nilai'][$k] ?? 0), array_keys($kolom))));
            }
            if ($d['rekap']['total']) {
                $tulis(array_merge(['', '', 'JUMLAH', ''], array_map(fn ($k) => $angka($d['rekap']['total'][$k]), array_keys($kolom))));
            }
            foreach ($d['rekap']['ringkas_label'] ?? [] as $b) {
                $tulis(['', '', $b['nama'], $b['sub_kegiatan'], $angka($b['nilai']['belanja'])]);
            }
            fclose($out);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
