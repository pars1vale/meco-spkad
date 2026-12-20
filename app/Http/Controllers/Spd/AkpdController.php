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
    /** Tombol aksi alur di halaman rincian. */
    public const AKSI = [
        'kunci' => ['label' => 'Kunci', 'warna' => 'warning', 'konfirmasi' => 'AKPD dikunci dan tidak dapat diubah lagi sampai dibuka ulang.', 'alasan' => false],
        'buka-ulang' => ['label' => 'Buka ulang', 'warna' => 'light', 'konfirmasi' => 'AKPD dibuka kembali untuk diperbaiki.', 'alasan' => true],
        'validasi' => ['label' => 'Validasi', 'warna' => 'success', 'konfirmasi' => 'AKPD divalidasi dan menjadi batas anggaran kas SPD SKPD ini.', 'alasan' => false],
        'batal-validasi' => ['label' => 'Batal validasi', 'warna' => 'light-danger', 'konfirmasi' => 'Validasi dibatalkan; AKPD kembali dibuka dan SPD kembali memakai RAK penetapan.', 'alasan' => true],
    ];

    public const PESAN = [
        'kunci' => 'AKPD dikunci.', 'buka-ulang' => 'AKPD dibuka ulang.',
        'validasi' => 'AKPD divalidasi; SPD SKPD ini kini memakai AKPD sebagai batas anggaran kas.',
        'batal-validasi' => 'Validasi AKPD dibatalkan; AKPD dibuka kembali.',
    ];

    public function __construct(private readonly AkpdService $akpd) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(AkpdService::STATUS))],
            'q' => 'nullable|string|max:100',
            'tampil' => ['nullable', Rule::in(['ringkas', 'bulan'])],
            'jenis' => ['nullable', Rule::in(array_keys(AkpdService::JENIS))],
        ]);
        $jenis = $f['jenis'] ?? AkpdService::BELANJA;
        $tahun = (int) session('tahun_anggaran', now()->year);
        $semua = $this->akpd->daftar($request->user(), $tahun, [], $jenis);
        $hasil = empty($f['status']) && empty($f['q']) ? $semua : $this->akpd->daftar($request->user(), $tahun, $f, $jenis);

        $bulan = ($f['tampil'] ?? '') === 'bulan' ? $this->akpd->perBulan($hasil['baris'], $tahun, $jenis) : null;

        return view('spd.akpd.index', $hasil + [
            'f' => $f,
            'jenis' => $jenis,
            'perBulan' => $bulan,
            'jadwal' => $this->akpd->jadwal($tahun),
            'ringkas' => $this->akpd->ringkasStatus($semua['baris']),
            'bolehBuka' => $request->user()->can('akpd.buka'),
        ]);
    }

    public function buka(Request $request, int $unit): JsonResponse
    {
        $jenis = $request->validate(['jenis' => ['nullable', Rule::in(array_keys(AkpdService::JENIS))]])['jenis'] ?? AkpdService::BELANJA;
        $akpd = $this->akpd->buka($unit, (int) session('tahun_anggaran', now()->year), $jenis);
        $selisih = $this->akpd->selisih($akpd);
        $pesan = $jenis === AkpdService::BELANJA ? 'AKPD '.$akpd->unit->nama_unit.' dibuka; RAK penetapan disalin.'
            : 'AKPD '.$jenis.' '.$akpd->unit->nama_unit.' dibuka; nilai awal dibagi rata Januari–Desember.';
        if (bccomp($selisih, '0', 2) !== 0) {
            $pesan .= ' Masih ada selisih anggaran DPA − AKPD sebesar Rp '.number_format((float) $selisih, 2, ',', '.').' yang perlu diperbaiki.';
        }

        return response()->json(['message' => $pesan, 'id' => $akpd->id]);
    }

    public function rincian(Request $request, int $id): View
    {
        $akpd = $this->akpd->cari($id);
        $belanja = $akpd->jenis === AkpdService::BELANJA;
        $sub = $belanja ? $this->akpd->subKegiatan($akpd) : collect();
        $pilih = (int) $request->integer('sub');
        $aktif = $sub->firstWhere('id', $pilih) ?? $sub->first(fn ($s) => (int) $s->selisih > 0) ?? $sub->first();
        $boleh = $request->user()->can('akpd.edit') && $this->akpd->bolehUbah($akpd);

        return view('spd.akpd.rincian', [
            'akpd' => $akpd,
            'sub' => $sub,
            'aktif' => $aktif,
            'belanja' => $belanja,
            'rincian' => $belanja ? ($aktif ? $this->akpd->rincian($akpd, (int) $aktif->id) : collect()) : $this->akpd->rincian($akpd),
            'bulanan' => $this->akpd->bulanan($akpd),
            'masalah' => $this->akpd->masalah($akpd),
            'boleh' => $boleh,
            'aksi' => collect($this->akpd->aksiTersedia($akpd))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + ['url' => route('spd.akpd.aksi', [$akpd->id, $a])]])->all(),
            'js' => [
                'csrf' => csrf_token(),
                'url' => ['simpan' => route('spd.akpd.simpan', $akpd->id), 'bagi_rata' => route('spd.akpd.bagi-rata', $akpd->id)],
                'sub' => $aktif?->id,
                'belanja' => $belanja,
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
        $d = $request->validate(['sub' => 'nullable|integer', 'ids' => 'nullable|array', 'ids.*' => 'integer']);
        $n = $this->akpd->bagiRata($this->akpd->cari($id), isset($d['sub']) ? (int) $d['sub'] : null, $d['ids'] ?? null);

        return response()->json(['message' => "$n rincian dibagi rata ke bulan pelaksanaan."]);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $alasan = $request->validate(['alasan' => 'nullable|string|max:1000'])['alasan'] ?? null;
        $this->akpd->jalankan($this->akpd->cari($id), $aksi, $alasan);

        return response()->json(['message' => self::PESAN[$aksi]]);
    }
}
