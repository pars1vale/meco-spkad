<?php

namespace App\Http\Controllers\Monitoring;

use App\Http\Controllers\Controller;
use App\Models\Organisasi\Unit;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\MonitoringPendapatanService;
use App\Services\Penatausahaan\SisaPaguService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Langkah 12g5: Monitoring Realisasi Pendapatan (P05). Filter lewat query string: kelompok, unit, per, q. */
class RealisasiPendapatanController extends Controller
{
    public function __invoke(Request $request, MonitoringPendapatanService $svc): View
    {
        $f = $request->validate([
            'kelompok' => ['nullable', Rule::in(array_keys(MonitoringPendapatanService::KELOMPOK))],
            'unit' => 'nullable|integer', 'per' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:100',
        ]);
        $user = $request->user();
        $tahun = (int) session('tahun_anggaran', now()->year);
        $semua = $user->aksesSemuaUnit();

        $unit = isset($f['unit']) ? Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->find($f['unit']) : null;
        abort_if(isset($f['unit']) && $unit === null, 404, 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        $unit ??= $semua ? null : $svc->unitBerDpa($user, $tahun)->first();
        // rekap per unit hanya untuk pengguna semua unit; permintaan lain diabaikan (kembali ke bawaan)
        $opsiKelompok = $semua ? MonitoringPendapatanService::KELOMPOK : array_diff_key(MonitoringPendapatanService::KELOMPOK, ['skpd' => 1]);
        $kelompok = isset($opsiKelompok[$f['kelompok'] ?? '']) ? $f['kelompok'] : ($unit === null && $semua ? 'skpd' : 'rekening');

        return view('monitoring.realisasi-pendapatan', $svc->hasil($user, $tahun, $kelompok, $unit?->id, $f) + [
            'f' => $f,
            'kelompok' => $kelompok,
            'unitPilih' => $unit,
            'unitLabel' => $unit ? app(UnitService::class)->label($unit) : null,
            'jadwal' => app(SisaPaguService::class)->jadwalDpaAktif($tahun),
            'opsiKelompok' => $opsiKelompok,
        ]);
    }
}
