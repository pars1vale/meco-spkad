<?php

namespace App\Http\Controllers\Penganggaran;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penganggaran\RakRequest;
use App\Models\Penjadwalan\Jadwal;
use App\Services\MasterData\MasterDataService;
use App\Services\Penganggaran\RakDaftarService;
use App\Services\Penganggaran\RakService;
use App\Services\Penganggaran\RenjaService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 8c: Anggaran Kas (RAK). Daftar baca saja + halaman isi RAK per sub kegiatan. */
class RakController extends MasterDataController
{
    protected string $route = 'penganggaran.rak';

    protected string|array $izin = 'rak';

    protected function service(): MasterDataService
    {
        return app(RakDaftarService::class);
    }

    private function rak(): RakService
    {
        return app(RakService::class);
    }

    protected function request(): string
    {
        return RakRequest::class; // tidak dipakai: daftar baca saja
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Anggaran Kas (RAK)',
            'breadcrumb' => ['Penganggaran', 'Anggaran Kas (RAK)'],
            'baca_saja' => true,
            'aksi' => [
                'isi' => ['label' => 'Isi anggaran kas', 'ikon' => 'ki-calendar', 'tautan' => true],
            ],
            'kolom' => [
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '175px'],
                ['data' => 'sub_kegiatan_teks', 'judul' => 'Sub Kegiatan', 'urut' => 'sub_kegiatan.kode_lengkap', 'lebar' => '300px'],
                ['data' => 'pagu_rincian', 'judul' => 'Total Rincian', 'format' => 'uang', 'urut' => 'sub_keg_bl.pagu_rincian'],
                ['data' => 'total_rak', 'judul' => 'Total RAK', 'format' => 'uang', 'urut' => 'total_rak'],
                ['data' => 'selisih', 'judul' => 'Selisih', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'sub_keg_bl.status'],
            ],
            'form' => [],
            'filter' => [
                ['nama' => 'jadwal', 'label' => 'Semua jadwal', 'tipe' => 'select', 'bawaan' => app(RenjaService::class)->jadwalDefault()?->id,
                    'opsi' => Jadwal::query()->where('tahun_anggaran', session('tahun_anggaran'))->orderByDesc('waktu_mulai')->pluck('nama_jadwal', 'id')->all()],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => RenjaService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        $rak = bcadd((string) ($model->total_rak ?? 0), '0', 2);

        return array_merge(parent::baris($model), [
            'unit_teks' => $model->unit->nama_unit,
            'sub_kegiatan_teks' => $model->subKegiatan->kode_lengkap.' '.$model->subKegiatan->nama_sub_kegiatan,
            'total_rak' => $rak,
            'selisih' => bcsub((string) $model->pagu_rincian, $rak, 2),
            'status_teks' => RenjaService::STATUS[$model->status],
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        return ['isi' => route('penganggaran.rak.isi', $model->id)];
    }

    // ------------------------------------------------------------------ halaman isi

    public function isi(int $id): View
    {
        $m = $this->rak()->dokumen($id);
        $m->load(['subKegiatan', 'jadwal']);
        $rincian = $this->rak()->rincian($m);
        $boleh = auth()->user()->can('rak.edit') && $this->rak()->bolehUbah($m);

        return view('penganggaran.rak.isi', [
            'm' => $m,
            'judul' => app(RenjaService::class)->label($m),
            'status' => RenjaService::STATUS[$m->status],
            'rincian' => $rincian,
            'masalah' => $this->rak()->masalah($m),
            'boleh' => $boleh,
            'bulan' => RenjaService::BULAN,
            'js' => [
                'csrf' => csrf_token(),
                'url' => ['simpan' => route('penganggaran.rak.simpan', $m->id), 'bagi_rata' => route('penganggaran.rak.bagi-rata', $m->id)],
                'pelaksanaan' => [$m->waktu_pelaksanaan_start, $m->waktu_pelaksanaan_finish],
            ],
        ]);
    }

    public function simpan(RakRequest $request, int $id): JsonResponse
    {
        $this->rak()->simpan($this->rak()->dokumen($id), $request->validated()['nilai']);

        return response()->json(['message' => 'Anggaran kas disimpan.']);
    }

    public function bagiRata(Request $request, int $id): JsonResponse
    {
        $ids = $request->validate(['ids' => ['nullable', 'array'], 'ids.*' => ['integer']])['ids'] ?? null;
        $n = $this->rak()->bagiRata($this->rak()->dokumen($id), $ids);

        return response()->json(['message' => "$n rincian dibagi rata ke bulan pelaksanaan."]);
    }
}
