<?php

namespace App\Http\Controllers\Spd;

use App\Http\Controllers\Controller;
use App\Services\Spd\AkpdService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Langkah 12i: Anggaran Kas Pemerintah Daerah (AKPD) belanja. Daftar SKPD + buka AKPD per SKPD. */
class AkpdController extends Controller
{
    public function __construct(private readonly AkpdService $akpd) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(AkpdService::STATUS))],
            'q' => 'nullable|string|max:100',
        ]);
        $tahun = (int) session('tahun_anggaran', now()->year);
        $semua = $this->akpd->daftar($request->user(), $tahun);
        $hasil = empty($f['status']) && empty($f['q']) ? $semua : $this->akpd->daftar($request->user(), $tahun, $f);

        return view('spd.akpd.index', $hasil + [
            'f' => $f,
            'jadwal' => $this->akpd->jadwal($tahun),
            'ringkas' => $this->akpd->ringkasStatus($semua['baris']),
            'bolehBuka' => $request->user()->can('akpd.buka'),
        ]);
    }

    public function buka(Request $request, int $unit): JsonResponse
    {
        $akpd = $this->akpd->buka($unit, (int) session('tahun_anggaran', now()->year));
        $selisih = $this->akpd->selisih($akpd);
        $pesan = 'AKPD '.$akpd->unit->nama_unit.' dibuka; RAK penetapan disalin.';
        if (bccomp($selisih, '0', 2) !== 0) {
            $pesan .= ' Masih ada selisih anggaran DPA − AKPD sebesar Rp '.number_format((float) $selisih, 2, ',', '.').' yang perlu diperbaiki.';
        }

        return response()->json(['message' => $pesan, 'id' => $akpd->id]);
    }
}
