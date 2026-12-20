<?php

namespace App\Http\Controllers\Spd;

use App\Http\Controllers\Controller;
use App\Http\Requests\Spd\AkpdRequest;
use App\Services\Spd\AkpdService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Langkah 12i: Anggaran Kas Pemerintah Daerah (AKPD) belanja. Daftar SKPD, buka AKPD per SKPD, grid perbaikan per sub kegiatan. */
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

    public function rincian(Request $request, int $id): View
    {
        $akpd = $this->akpd->cari($id);
        $sub = $this->akpd->subKegiatan($akpd);
        $pilih = (int) $request->integer('sub');
        $aktif = $sub->firstWhere('id', $pilih) ?? $sub->first(fn ($s) => (int) $s->selisih > 0) ?? $sub->first();
        $boleh = $request->user()->can('akpd.edit') && $this->akpd->bolehUbah($akpd);

        return view('spd.akpd.rincian', [
            'akpd' => $akpd,
            'sub' => $sub,
            'aktif' => $aktif,
            'rincian' => $aktif ? $this->akpd->rincian($akpd, (int) $aktif->id) : collect(),
            'bulanan' => $this->akpd->bulanan($akpd),
            'masalah' => $this->akpd->masalah($akpd),
            'boleh' => $boleh,
            'js' => [
                'csrf' => csrf_token(),
                'url' => ['simpan' => route('spd.akpd.simpan', $akpd->id), 'bagi_rata' => route('spd.akpd.bagi-rata', $akpd->id)],
                'sub' => $aktif?->id,
            ],
        ]);
    }

    public function simpan(AkpdRequest $request, int $id): JsonResponse
    {
        $n = $this->akpd->simpan($this->akpd->cari($id), $request->validated()['nilai']);

        return response()->json(['message' => "AKPD $n rincian disimpan."]);
    }

    public function bagiRata(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['sub' => 'required|integer', 'ids' => 'nullable|array', 'ids.*' => 'integer']);
        $n = $this->akpd->bagiRata($this->akpd->cari($id), (int) $d['sub'], $d['ids'] ?? null);

        return response()->json(['message' => "$n rincian dibagi rata ke bulan pelaksanaan."]);
    }
}
