<?php

namespace App\Http\Controllers\StandarHarga;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\StandarHarga\KelompokStandarHargaRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\StandarHarga\KelompokStandarHargaService;

class KelompokStandarHargaController extends MasterDataController
{
    protected string $route = 'standar-harga.kelompok';

    protected string|array $izin = 'standar-harga';

    protected function service(): MasterDataService
    {
        return app(KelompokStandarHargaService::class);
    }

    protected function request(): string
    {
        return KelompokStandarHargaRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Kelompok Standar Harga',
            'breadcrumb' => ['Standar Harga', 'Kelompok'],
            'kolom' => [
                ['data' => 'kode_kel_standar_harga', 'judul' => 'Kode', 'urut' => 'kode_kel_standar_harga', 'format' => 'kode', 'lebar' => '150px'],
                ['data' => 'nama_kel_standar_harga', 'judul' => 'Nama Kelompok', 'urut' => 'nama_kel_standar_harga', 'lebar' => '300px'],
                ['data' => 'jumlah_item', 'judul' => 'Item TA Ini', 'format' => 'angka'],
            ],
            'form' => [
                ['nama' => 'kode_kel_standar_harga', 'label' => 'Kode kelompok', 'tipe' => 'text', 'wajib' => true, 'maks' => 50, 'bantuan' => 'Contoh: 1.1.12.01.03.0007'],
                ['nama' => 'nama_kel_standar_harga', 'label' => 'Nama kelompok', 'tipe' => 'textarea', 'wajib' => true],
            ],
        ];
    }
}
