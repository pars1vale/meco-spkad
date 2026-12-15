<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Pengaturan\PerangkatDaerahRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Referensi\Nomenklatur\BidangUrusanService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerangkatDaerahController extends MasterDataController
{
    protected string $route = 'pengaturan.perangkat-daerah';

    protected string|array $izin = 'unit';

    protected function service(): MasterDataService
    {
        return app(UnitService::class);
    }

    protected function request(): string
    {
        return PerangkatDaerahRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Perangkat Daerah',
            'breadcrumb' => ['Pengaturan', 'Perangkat Daerah'],
            'ukuran_modal' => 'mw-750px',
            'kolom' => [
                ['data' => 'kode_unit', 'judul' => 'Kode', 'urut' => 'unit.kode_unit', 'format' => 'kode', 'lebar' => '175px'],
                ['data' => 'nama_unit', 'judul' => 'Nama', 'urut' => 'unit.nama_unit', 'lebar' => '250px'],
                ['data' => 'jenis', 'judul' => 'Jenis'],
                ['data' => 'induk_teks', 'judul' => 'Induk (SKPD)', 'lebar' => '200px'],
                ['data' => 'bidang_teks', 'judul' => 'Bidang Urusan', 'lebar' => '200px'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif', 'urut' => 'unit.active'],
            ],
            'form' => [
                ['nama' => 'id_induk', 'label' => 'Induk (SKPD)', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan',
                    'filter_tetap' => ['skpd' => 1], 'bantuan' => 'Kosongkan bila unit ini SKPD; isi untuk sub unit.'],
                ['nama' => 'kode_unit', 'label' => 'Kode unit', 'tipe' => 'text', 'wajib' => true, 'maks' => 50, 'lebar' => 6],
                ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true, 'lebar' => 6],
                ['nama' => 'nama_unit', 'label' => 'Nama unit', 'tipe' => 'textarea', 'wajib' => true],
                ['nama' => 'bidang_urusan', 'label' => 'Bidang urusan', 'tipe' => 'select-ajax-multi', 'sumber' => 'referensi.bidang-urusan.opsi',
                    'bantuan' => 'Maksimal '.UnitService::MAKS_BIDANG_URUSAN.'; urutan pilihan menjadi bidang urusan 1, 2, 3.'],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => ['skpd' => 'SKPD', 'sub' => 'Sub Unit']],
                ['nama' => 'induk', 'label' => 'Semua SKPD', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'filter_tetap' => ['skpd' => 1]],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'jenis' => $model->id_induk === null ? 'SKPD' : 'Sub Unit',
            'induk_teks' => $model->induk?->nama_unit ?? '-',
            'bidang_teks' => $model->unitBidangUrusan->map(fn ($b) => $b->bidangUrusan?->kode_bidang_urusan)->filter()->implode(', ') ?: '-',
        ]);
    }

    protected function nilaiForm(Model $model): array
    {
        return array_merge(parent::nilaiForm($model), [
            'bidang_urusan' => $model->unitBidangUrusan->pluck('id_bidang_urusan')->all(),
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        $bidang = app(BidangUrusanService::class);

        return [
            'id_induk' => $model->induk ? $this->service()->label($model->induk) : null,
            'bidang_urusan' => $model->unitBidangUrusan->filter(fn ($b) => $b->bidangUrusan)
                ->mapWithKeys(fn ($b) => [$b->id_bidang_urusan => $bidang->label($b->bidangUrusan)])->all(),
        ];
    }

    /**
     * Pilihan unit untuk form di modul lain (pegawai, pejabat, perpanjangan jadwal, ...): cukup login,
     * hasil sudah dibatasi cakupan unit user. Filter: skpd=1 (hanya SKPD), induk=<id>.
     */
    public function pilihan(Request $request): JsonResponse
    {
        return $this->opsi($request);
    }
}
