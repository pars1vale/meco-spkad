<?php

namespace App\Http\Controllers\Monitoring;

use App\Http\Controllers\Controller;
use App\Models\Organisasi\Unit;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\MonitoringSisaPaguService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Spd\KebijakanSpdService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Langkah 13c: Monitoring Sisa Pagu (F15). Filter lewat query string: kelompok, unit, semua_sub_unit, per, q. */
class SisaPaguController extends Controller
{
    public function __invoke(Request $request, MonitoringSisaPaguService $svc): View
    {
        $f = $request->validate([
            'kelompok' => ['nullable', Rule::in(array_keys(MonitoringSisaPaguService::KELOMPOK))],
            'unit' => 'nullable|integer', 'semua_sub_unit' => 'nullable|boolean', 'per' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:100',
        ]);
        $user = $request->user();
        $tahun = (int) session('tahun_anggaran', now()->year);
        $semua = $user->aksesSemuaUnit();

        $unit = isset($f['unit']) ? Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->find($f['unit']) : null;
        abort_if(isset($f['unit']) && $unit === null, 404, 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        $unit ??= $semua ? null : $svc->skpdDalamCakupan($user, $tahun)->first();
        // rekap per SKPD hanya untuk pengguna yang melihat semua unit; permintaan lain diabaikan (kembali ke bawaan)
        $opsiKelompok = $semua ? MonitoringSisaPaguService::KELOMPOK : array_diff_key(MonitoringSisaPaguService::KELOMPOK, ['skpd' => 1]);
        $kelompok = isset($opsiKelompok[$f['kelompok'] ?? '']) ? $f['kelompok'] : ($unit === null && $semua ? 'skpd' : 'sub_kegiatan');
        $hasil = $svc->hasil($user, $tahun, $kelompok, $unit?->id, $f);
        $k = app(KebijakanSpdService::class)->kebijakan($tahun);

        return view('monitoring.sisa-pagu', $hasil + [
            'f' => $f,
            'kelompok' => $kelompok,
            'unitPilih' => $unit,
            'unitLabel' => $unit ? app(UnitService::class)->label($unit) : null,
            'jadwal' => app(SisaPaguService::class)->jadwalDpaAktif($tahun),
            'levelSpd' => $k ? KebijakanSpdService::LABEL_LEVEL[KebijakanSpdService::level($k->penerbitanSpd)] : null,
            'opsiKelompok' => $opsiKelompok,
        ]);
    }
}
