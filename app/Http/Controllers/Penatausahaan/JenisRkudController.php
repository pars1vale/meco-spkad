<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\JenisRkudRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\JenisRkudService;

/** Langkah 11a: jenis rekening kas umum daerah. */
class JenisRkudController extends MasterDataController
{
    protected string $route = 'penatausahaan.kas-daerah.jenis-rkud';

    protected string|array $izin = KasDaerah::IZIN;

    protected function service(): MasterDataService
    {
        return app(JenisRkudService::class);
    }

    protected function request(): string
    {
        return JenisRkudRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Jenis RKUD',
            'breadcrumb' => ['Data Penatausahaan', 'Bank & RKUD', 'Jenis RKUD'],
            'kolom' => [
                ['data' => 'kode_jenis_rkud', 'judul' => 'Kode', 'urut' => 'kode_jenis_rkud', 'format' => 'kode', 'lebar' => '120px'],
                ['data' => 'nama_jenis_rkud', 'judul' => 'Nama Jenis', 'urut' => 'nama_jenis_rkud'],
            ],
            'form' => [
                ['nama' => 'kode_jenis_rkud', 'label' => 'Kode', 'tipe' => 'text', 'wajib' => true, 'maks' => 20, 'lebar' => 4],
                ['nama' => 'nama_jenis_rkud', 'label' => 'Nama jenis', 'tipe' => 'text', 'wajib' => true, 'lebar' => 8,
                    'bantuan' => 'Mis. RKUD Utama, RKUD Penerimaan, RKUD Pengeluaran.'],
            ],
        ];
    }
}
