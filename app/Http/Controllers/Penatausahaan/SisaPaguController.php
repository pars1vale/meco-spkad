<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\Controller;
use App\Models\Organisasi\Unit;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Spd\KebijakanSpdService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Langkah 12a (F03): data modal "Pilih Rincian DPA" — posisi pagu per rincian DPA aktif unit.
 * Dipakai form SPP (12b), SPJ (12e), dan Monitoring Sisa Pagu (F15, langkah 13).
 */
class SisaPaguController extends Controller
{
    public function __construct(private readonly SisaPaguService $sisaPagu) {}

    /** ?unit=&q=&sub_kegiatan=&kecuali_spp=&kecuali_spj=&semua_sub_unit= */
    public function rincian(Request $request): JsonResponse
    {
        $f = $request->validate([
            'unit' => 'required|integer', 'q' => 'nullable|string|max:100', 'sub_kegiatan' => 'nullable|integer',
            'kecuali_spp' => 'nullable|integer', 'kecuali_spj' => 'nullable|integer', 'semua_sub_unit' => 'nullable|boolean',
        ]);
        $tahun = (int) session('tahun_anggaran', now()->year);
        $unit = Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->find($f['unit']);
        abort_if($unit === null, 404, 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');

        $jadwal = $this->sisaPagu->jadwalDpaAktif($tahun);
        $k = app(KebijakanSpdService::class)->kebijakan($tahun);
        $baris = $this->sisaPagu->rincian($unit->id, ['tahun' => $tahun] + array_filter($f, fn ($v) => $v !== null && $v !== ''));

        return response()->json([
            'jadwal' => $jadwal?->nama_jadwal,
            'level_spd' => $k ? KebijakanSpdService::LABEL_LEVEL[KebijakanSpdService::level($k->penerbitanSpd)] : null,
            'pesan' => match (true) {
                $jadwal === null => 'Belum ada jadwal DPA aktif pada TA ini.',
                $baris->isEmpty() && ! ($f['q'] ?? null) => 'Unit ini belum memiliki DPA belanja yang disahkan pada jadwal DPA aktif.',
                $k === null => 'Kebijakan SPD TA ini belum diatur; sisa SPD belum dapat dihitung.',
                default => null,
            },
            'data' => $baris->values(),
        ]);
    }
}
