<?php

namespace App\Http\Controllers\Spd;

use App\Http\Controllers\Controller;
use App\Models\Spd\PenerbitanSpd;
use App\Models\Spd\PeriodeSpd;
use App\Services\Spd\KebijakanSpdService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 10: F16 Kebijakan SPD per tahun anggaran (periode & level penerbitan) + pratinjau periode. */
class KebijakanSpdController extends Controller
{
    public function __construct(private readonly KebijakanSpdService $kebijakan) {}

    public function index(): View
    {
        $k = $this->kebijakan->kebijakan();

        return view('spd.kebijakan', [
            'k' => $k,
            'periode' => PeriodeSpd::query()->orderBy('id')->pluck('nama_periode_spd', 'id'),
            'penerbitan' => PenerbitanSpd::query()->orderBy('id')->pluck('nama_penerbitan_spd', 'id'),
            'daftar' => $k ? KebijakanSpdService::daftarPeriode($k) : [],
            'sah' => $this->kebijakan->jumlahSah(),
            'terkunci' => $this->kebijakan->terkunci(),
            'bolehUbah' => auth()->user()->can('kebijakan-spd.edit'),
            'tahun' => (int) session('tahun_anggaran'),
        ]);
    }

    public function simpan(Request $request): JsonResponse
    {
        $data = $request->validate(['id_periode_spd' => 'required|integer', 'id_penerbitan_spd' => 'required|integer'], [],
            ['id_periode_spd' => 'Periode SPD', 'id_penerbitan_spd' => 'Level penerbitan']);
        $this->kebijakan->simpan((int) $data['id_periode_spd'], (int) $data['id_penerbitan_spd']);

        return response()->json(['message' => 'Kebijakan SPD disimpan.']);
    }
}
