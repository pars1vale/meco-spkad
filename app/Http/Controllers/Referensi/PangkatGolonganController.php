<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\PangkatGolonganRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\PangkatGolonganService;

class PangkatGolonganController extends MasterDataController
{
    protected string $route = 'referensi.pangkat-golongan';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(PangkatGolonganService::class);
    }

    protected function request(): string
    {
        return PangkatGolonganRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Pangkat Golongan',
            'breadcrumb' => ['Referensi', 'Pangkat Golongan'],
            'kolom' => [
                ['data' => 'kode_panggol', 'judul' => 'Kode', 'urut' => 'kode_panggol', 'format' => 'kode'],
                ['data' => 'nama_pangkat', 'judul' => 'Pangkat', 'urut' => 'nama_pangkat', 'lebar' => '200px'],
                ['data' => 'nama_golongan', 'judul' => 'Golongan', 'urut' => 'nama_golongan'],
            ],
            'form' => [
                ['nama' => 'kode_panggol', 'label' => 'Kode', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6, 'maks' => 10, 'bantuan' => 'Contoh: IV/b'],
                ['nama' => 'nama_golongan', 'label' => 'Golongan', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6, 'maks' => 20],
                ['nama' => 'nama_pangkat', 'label' => 'Pangkat', 'tipe' => 'text', 'wajib' => true, 'maks' => 100],
            ],
        ];
    }
}
