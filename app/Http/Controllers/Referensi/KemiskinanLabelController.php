<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\KemiskinanLabelRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\KemiskinanLabelService;

class KemiskinanLabelController extends MasterDataController
{
    protected string $route = 'referensi.kemiskinan-label';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(KemiskinanLabelService::class);
    }

    protected function request(): string
    {
        return KemiskinanLabelRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Label Kemiskinan Ekstrem',
            'breadcrumb' => ['Referensi', 'Label Kemiskinan'],
            'kolom' => [
                ['data' => 'kelompok_teks', 'judul' => 'Kelompok', 'urut' => 'kelompok_teks', 'lebar' => '200px'],
                ['data' => 'sifat_teks', 'judul' => 'Sifat'],
                ['data' => 'strategi_teks', 'judul' => 'Strategi', 'lebar' => '200px'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif'],
            ],
            'form' => [
                ['nama' => 'kelompok_teks', 'label' => 'Kelompok', 'tipe' => 'textarea', 'wajib' => true],
                ['nama' => 'sifat_teks', 'label' => 'Sifat', 'tipe' => 'textarea'],
                ['nama' => 'strategi_teks', 'label' => 'Strategi', 'tipe' => 'textarea'],
                ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true],
            ],
            'filter' => [
                ['nama' => 'active', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => ['1' => 'Aktif', '0' => 'Nonaktif']],
            ],
        ];
    }
}
