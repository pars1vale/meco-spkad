<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\Controller;
use App\Services\Penatausahaan\DashboardPenatausahaanService;
use App\Services\Penatausahaan\SisaPaguService;
use Illuminate\Contracts\View\View;

/** Langkah 13a: Dashboard Penatausahaan (F00). */
class DashboardPenatausahaanController extends Controller
{
    public function index(): View
    {
        $svc = DashboardPenatausahaanService::untuk(auth()->user());
        $tahun = (int) session('tahun_anggaran', now()->year);

        return view('penatausahaan.dashboard', [
            'tahun' => $tahun,
            'jadwal' => app(SisaPaguService::class)->jadwalDpaAktif($tahun),
            'kartu' => $svc->kartu(),
            'tugas' => $svc->tugas(),
            'grafik' => $svc->grafikSp2d(),
        ]);
    }
}
