<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penjadwalan\SubTahapRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Penjadwalan\SubTahapService;
use Illuminate\Database\Eloquent\Model;

class SubTahapController extends MasterDataController
{
    protected string $route = 'penjadwalan.sub-tahap';

    protected string|array $izin = 'jadwal';

    protected function service(): MasterDataService
    {
        return app(SubTahapService::class);
    }

    protected function request(): string
    {
        return SubTahapRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Sub Tahap',
            'breadcrumb' => ['Penjadwalan', 'Sub Tahap'],
            'kolom' => [
                ['data' => 'tahap.nama_tahap', 'judul' => 'Tahap'],
                ['data' => 'nama_sub_tahap', 'judul' => 'Nama Sub Tahap', 'urut' => 'sub_tahap.nama_sub_tahap', 'lebar' => '250px'],
            ],
            'form' => [
                ['nama' => 'id_tahap', 'label' => 'Tahap', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.tahap.opsi', 'wajib' => true],
                ['nama' => 'nama_sub_tahap', 'label' => 'Nama sub tahap', 'tipe' => 'text', 'wajib' => true],
            ],
            'filter' => [
                ['nama' => 'tahap', 'label' => 'Semua tahap', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.tahap.opsi'],
            ],
        ];
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_tahap' => $model->tahap->nama_tahap];
    }
}
