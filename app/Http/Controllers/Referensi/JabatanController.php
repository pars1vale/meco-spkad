<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\JabatanRequest;
use App\Models\Referensi\Jabatan;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\JabatanService;
use Illuminate\Database\Eloquent\Model;

class JabatanController extends MasterDataController
{
    protected string $route = 'referensi.jabatan';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(JabatanService::class);
    }

    protected function request(): string
    {
        return JabatanRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Jabatan',
            'breadcrumb' => ['Referensi', 'Jabatan'],
            'kolom' => [
                ['data' => 'kode', 'judul' => 'Kode', 'urut' => 'kode', 'format' => 'kode'],
                ['data' => 'nama_jabatan', 'judul' => 'Nama Jabatan', 'urut' => 'nama_jabatan', 'lebar' => '250px'],
                ['data' => 'sistem', 'judul' => 'Jabatan Sistem', 'format' => 'ya'],
            ],
            'form' => [
                ['nama' => 'kode', 'label' => 'Kode', 'tipe' => 'text', 'wajib' => true, 'maks' => 30, 'kunci_saat_ubah' => true,
                    'bantuan' => 'Huruf kapital, angka, garis bawah. Tidak dapat diubah setelah disimpan.'],
                ['nama' => 'nama_jabatan', 'label' => 'Nama jabatan', 'tipe' => 'text', 'wajib' => true],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), ['sistem' => isset(Jabatan::SISTEM[$model->kode])]);
    }
}
