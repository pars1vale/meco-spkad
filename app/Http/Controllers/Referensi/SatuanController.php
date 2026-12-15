<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\SatuanRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\SatuanService;

class SatuanController extends MasterDataController
{
    protected string $route = 'referensi.satuan';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(SatuanService::class);
    }

    protected function request(): string
    {
        return SatuanRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Satuan',
            'breadcrumb' => ['Referensi', 'Satuan'],
            'kolom' => [['data' => 'nama_satuan', 'judul' => 'Nama Satuan', 'urut' => 'nama_satuan']],
            'form' => [['nama' => 'nama_satuan', 'label' => 'Nama satuan', 'tipe' => 'text', 'wajib' => true, 'maks' => 100]],
        ];
    }
}
