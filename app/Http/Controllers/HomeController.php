<?php

namespace App\Http\Controllers;

use App\Models\Referensi\Akun;
use App\Models\Referensi\Kegiatan;
use App\Models\Referensi\Program;
use App\Models\Referensi\SubKegiatan;
use App\Services\Penganggaran\DashboardAnggaranService;
use Illuminate\Http\Request;

/** Langkah 13b: Dashboard Anggaran (route home) — angka anggaran pada jadwal acuan (?jadwal=), dibatasi cakupan unit. */
class HomeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $tahun = (int) session('tahun_anggaran', now()->year);
        $svc = DashboardAnggaranService::untuk($request->user());
        $jadwal = $svc->jadwalAcuan($request->integer('jadwal') ?: null);
        $rekening = Akun::query()->where('tahun_anggaran', $tahun)->where('level', 6)
            ->groupBy('jenis_akun')->selectRaw('jenis_akun, COUNT(*) AS n')->pluck('n', 'jenis_akun');

        return view('dashboard.home', [
            'tahun' => $tahun,
            'daftarJadwal' => $svc->daftarJadwal(),
            'jadwal' => $jadwal,
            'apbd' => $jadwal ? $svc->apbd($jadwal) : null,
            'tematik' => $jadwal ? $svc->tematik($jadwal) : null,
            'khusus' => $jadwal ? $svc->belanjaKhusus($jadwal) : null,
            'progres' => $jadwal ? $svc->progres($jadwal) : null,
            'perSkpd' => $jadwal ? $svc->paguPerSkpd($jadwal) : collect(),
            'terakhir' => $jadwal ? $svc->terakhirDiubah($jadwal) : null,
            'unit' => $svc->jumlahUnit(),
            'referensi' => ['Program' => Program::query()->count(), 'Kegiatan' => Kegiatan::query()->count(), 'Sub Kegiatan' => SubKegiatan::query()->count()],
            'jenisRekening' => ['Pendapatan' => (int) ($rekening['pendapatan'] ?? 0), 'Belanja' => (int) ($rekening['belanja'] ?? 0),
                'Pembiayaan' => (int) ($rekening['pembiayaan'] ?? 0)],
            'statusLabel' => DashboardAnggaranService::STATUS,
        ]);
    }
}
