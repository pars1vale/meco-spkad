<?php

namespace App\Http\Controllers\Penganggaran;

use App\Http\Controllers\Controller;
use App\Models\Penjadwalan\DokumenPenetapan;
use App\Services\Penganggaran\PenetapanService;
use App\Services\Penganggaran\RenjaService;
use App\Services\Penganggaran\VerifikasiTapdService;
use App\Services\Penjadwalan\DokumenPenetapanService;
use App\Services\Penjadwalan\JadwalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 8f: Penetapan Anggaran per jadwal (pemeriksaan, tetapkan, kunci). */
class PenetapanController extends Controller
{
    public function __construct(private readonly PenetapanService $penetapan) {}

    public function index(Request $request): View
    {
        $daftar = $this->penetapan->daftarJadwal();
        $pilih = $request->integer('jadwal') ?: ($daftar->firstWhere('status', 'ditutup') ?? $daftar->first())?->id;
        $j = $pilih ? $this->penetapan->cariJadwal($pilih) : null;
        $data = ['daftar' => $daftar, 'j' => $j];

        if ($j) {
            $dokumen = $this->penetapan->dokumen($j);
            $semua = collect($dokumen)->flatten(1);
            $data += [
                'ringkasan' => $this->penetapan->ringkasan($j, $dokumen),
                'periksa' => $this->penetapan->periksa($j, $dokumen),
                'anggaran' => PenetapanService::tahapAnggaran($j),
                'dokPenetapan' => DokumenPenetapan::query()->where('id_jadwal', $j->id)->orderBy('tanggal')->get(),
                'jenisDokPenetapan' => DokumenPenetapanService::JENIS,
                'jumlah' => [
                    'semua' => $semua->count(),
                    'divalidasi' => $semua->where('status', 'divalidasi')->count(),
                    'ditetapkan' => $semua->where('status', 'ditetapkan')->count(),
                    'dikunci' => $semua->where('status', 'dikunci')->count(),
                ],
                'statusJadwal' => JadwalService::STATUS[$j->status],
                'status' => RenjaService::STATUS,
                'jenis' => PenetapanService::JENIS,
                'label' => fn (string $jenis, $m) => $jenis === 'sub_keg_bl'
                    ? $m->subKegiatan->kode_lengkap.' '.$m->subKegiatan->nama_sub_kegiatan
                    : $m->akun->kode_akun.' '.$m->akun->nama_akun.' – '.$m->uraian,
                'tautan' => fn (string $jenis, $m) => auth()->user()->canAny(VerifikasiTapdService::JENIS[$jenis]['izin'])
                    ? route('penganggaran.verifikasi.detail', [$jenis, $m->id]) : null,
            ];
        }

        return view('penganggaran.penetapan.index', $data);
    }

    public function tetapkan(int $id): JsonResponse
    {
        $n = $this->penetapan->tetapkan($this->penetapan->cariJadwal($id));

        return response()->json(['message' => "$n dokumen ditetapkan."]);
    }

    public function kunci(int $id): JsonResponse
    {
        $n = $this->penetapan->kunci($this->penetapan->cariJadwal($id));

        return response()->json(['message' => "$n dokumen dan jadwal dikunci. Jadwal kini dapat dijadikan DPA aktif di menu Penjadwalan."]);
    }
}
