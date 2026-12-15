<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\SpmLabelRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\SpmLabelService;

class SpmLabelController extends MasterDataController
{
    protected string $route = 'referensi.spm-label';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(SpmLabelService::class);
    }

    protected function request(): string
    {
        return SpmLabelRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Label SPM',
            'breadcrumb' => ['Referensi', 'Label SPM'],
            'ukuran_modal' => 'mw-800px',
            'kolom' => [
                ['data' => 'abjad_spm', 'judul' => 'Abjad', 'urut' => 'abjad_spm'],
                ['data' => 'spm_teks', 'judul' => 'Bidang SPM', 'urut' => 'spm_teks', 'lebar' => '200px'],
                ['data' => 'kode_layanan', 'judul' => 'Kode', 'urut' => 'kode_layanan', 'format' => 'kode'],
                ['data' => 'layanan_teks', 'judul' => 'Jenis Layanan', 'lebar' => '250px'],
                ['data' => 'is_kab_kota', 'judul' => 'Kab/Kota', 'format' => 'ya'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif'],
            ],
            'form' => [
                ['nama' => 'abjad_spm', 'label' => 'Abjad SPM', 'tipe' => 'text', 'wajib' => true, 'lebar' => 4, 'maks' => 10],
                ['nama' => 'kode_layanan', 'label' => 'Kode layanan', 'tipe' => 'text', 'wajib' => true, 'lebar' => 8, 'maks' => 50],
                ['nama' => 'spm_teks', 'label' => 'Bidang SPM', 'tipe' => 'textarea', 'wajib' => true],
                ['nama' => 'layanan_teks', 'label' => 'Jenis layanan', 'tipe' => 'textarea', 'wajib' => true],
                ['nama' => 'dashuk_teks', 'label' => 'Dasar hukum', 'tipe' => 'textarea'],
                ['nama' => 'is_kab_kota', 'label' => 'Kewenangan kab/kota', 'tipe' => 'switch', 'bawaan' => true, 'lebar' => 4],
                ['nama' => 'set_prov', 'label' => 'Kewenangan provinsi', 'tipe' => 'switch', 'lebar' => 4],
                ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true, 'lebar' => 4],
            ],
            'filter' => [
                ['nama' => 'active', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => ['1' => 'Aktif', '0' => 'Nonaktif']],
            ],
        ];
    }
}
