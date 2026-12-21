<?php

namespace App\Http\Controllers\Monitoring;

use App\Http\Controllers\Controller;
use App\Services\Penatausahaan\MonitoringPembiayaanService;
use App\Services\Penatausahaan\SisaPaguService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Langkah 12h5: PB03 Monitoring Realisasi Pembiayaan. Filter lewat query string: per, q. */
class RealisasiPembiayaanController extends Controller
{
    public function __invoke(Request $request, MonitoringPembiayaanService $svc): View
    {
        $f = $request->validate(['per' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:100']);
        $tahun = (int) session('tahun_anggaran', now()->year);

        return view('monitoring.realisasi-pembiayaan', $svc->hasil($request->user(), $tahun, $f) + [
            'f' => $f,
            'jadwal' => app(SisaPaguService::class)->jadwalDpaAktif($tahun),
        ]);
    }
}
