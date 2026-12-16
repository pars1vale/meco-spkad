<?php

namespace App\Http\Controllers;

use App\Models\Organisasi\Unit;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Referensi\Akun;
use App\Models\Referensi\Kegiatan;
use App\Models\Referensi\Program;
use App\Models\Referensi\SubKegiatan;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard sementara: tampilan lama, sumber data sudah tabel baru (skema 2026_12_14).
 * Dashboard Anggaran yang sebenarnya dibangun di langkah 13.
 */
class HomeController extends Controller
{
    /** Awalan kode akun belanja (Permendagri 90): hibah, bantuan sosial, bantuan keuangan. */
    private const AKUN = ['hibah' => '5.1.05', 'bansos' => '5.1.06', 'bankeu' => '5.4.02'];

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $tahun = (int) session('tahun_anggaran');
        $rekening = Akun::query()->where('tahun_anggaran', $tahun)->where('level', 6)
            ->groupBy('jenis_akun')->selectRaw('jenis_akun, COUNT(*) AS n')->pluck('n', 'jenis_akun');
        $unit = Unit::query()->where('tahun_anggaran', $tahun)->groupBy('is_skpd')->selectRaw('is_skpd, COUNT(*) AS n')->pluck('n', 'is_skpd');
        $belanja = $this->belanjaPerJenis($tahun);

        return view('dashboard.home', [
            'totalProgram' => Program::query()->count(),
            'totalKegiatan' => Kegiatan::query()->count(),
            'totalSubKegiatan' => SubKegiatan::query()->count(),
            'totalSkpd' => (int) ($unit[1] ?? 0),
            'totalUnitSkpd' => (int) ($unit[0] ?? 0),
            'totalRekPendapatan' => (int) ($rekening['pendapatan'] ?? 0),
            'totalRekBelanja' => (int) ($rekening['belanja'] ?? 0),
            'totalRekPembiayaan' => (int) ($rekening['pembiayaan'] ?? 0),
            'totalBelanjaHibah' => $belanja['hibah'],
            'totalBelanjaBansos' => $belanja['bansos'],
            'totalBelanjaBankeu' => $belanja['bankeu'],
        ]);
    }

    /**
     * Σ rincian belanja aktif per jenis pada jadwal acuan (DPA aktif, selainnya jadwal terbaru TA).
     *
     * @return array{hibah: float, bansos: float, bankeu: float}
     */
    private function belanjaPerJenis(int $tahun): array
    {
        $jadwal = Jadwal::query()->where('tahun_anggaran', $tahun)->orderByDesc('is_dpa_aktif')->orderByDesc('waktu_mulai')->value('id');
        $hasil = array_fill_keys(array_keys(self::AKUN), 0.0);
        if ($jadwal === null) {
            return $hasil;
        }

        $kasus = collect(self::AKUN)->map(fn ($kode, $jenis) => "WHEN a.kode_akun LIKE '$kode%' THEN '$jenis'")->implode(' ');
        $total = DB::table('rka_rincian as r')
            ->join('rka_kelompok as k', 'k.id', '=', 'r.id_kelompok')
            ->join('sub_keg_bl as s', 's.id', '=', 'k.id_sub_keg_bl')
            ->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->where('s.id_jadwal', $jadwal)->where('r.is_aktif', true)
            ->whereNull('r.deleted_at')->whereNull('k.deleted_at')->whereNull('s.deleted_at')
            ->groupBy('jenis')->selectRaw("CASE $kasus END AS jenis, SUM(r.total_harga) AS total")
            ->havingNotNull('jenis')->pluck('total', 'jenis');

        foreach ($total as $jenis => $nilai) {
            $hasil[$jenis] = (float) $nilai;
        }

        return $hasil;
    }
}
