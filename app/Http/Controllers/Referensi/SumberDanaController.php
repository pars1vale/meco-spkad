<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\SumberDanaRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\SumberDanaService;

class SumberDanaController extends MasterDataController
{
    protected string $route = 'referensi.sumber-dana';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(SumberDanaService::class);
    }

    protected function request(): string
    {
        return SumberDanaRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Sumber Dana',
            'breadcrumb' => ['Referensi', 'Sumber Dana'],
            'kolom' => [
                ['data' => 'kode_dana', 'judul' => 'Kode', 'urut' => 'kode_dana', 'format' => 'kode', 'lebar' => '125px'],
                ['data' => 'nama_dana', 'judul' => 'Nama', 'urut' => 'nama_dana', 'lebar' => '250px'],
                ['data' => 'sumber_dana', 'judul' => 'Kelompok', 'urut' => 'sumber_dana'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif'],
            ],
            'form' => [
                ['nama' => 'kode_dana', 'label' => 'Kode', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6, 'maks' => 50],
                ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true, 'lebar' => 6],
                ['nama' => 'nama_dana', 'label' => 'Nama sumber dana', 'tipe' => 'textarea', 'wajib' => true],
                ['nama' => 'sumber_dana', 'label' => 'Kelompok sumber dana', 'tipe' => 'text', 'maks' => 100],
            ],
            'filter' => [
                ['nama' => 'active', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => ['1' => 'Aktif', '0' => 'Nonaktif']],
            ],
        ];
    }
}
