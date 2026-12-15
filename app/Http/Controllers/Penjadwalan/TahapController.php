<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penjadwalan\TahapRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Penjadwalan\TahapService;
use Illuminate\Database\Eloquent\Model;

class TahapController extends MasterDataController
{
    protected string $route = 'penjadwalan.tahap';

    protected string|array $izin = 'jadwal';

    protected function service(): MasterDataService
    {
        return app(TahapService::class);
    }

    protected function request(): string
    {
        return TahapRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Tahap',
            'breadcrumb' => ['Penjadwalan', 'Tahap'],
            'kolom' => [
                ['data' => 'urutan', 'judul' => 'Urutan', 'urut' => 'urutan'],
                ['data' => 'kode', 'judul' => 'Kode', 'urut' => 'kode', 'format' => 'kode'],
                ['data' => 'nama_tahap', 'judul' => 'Nama Tahap', 'urut' => 'nama_tahap', 'lebar' => '200px'],
                ['data' => 'modul_teks', 'judul' => 'Modul', 'urut' => 'modul'],
                ['data' => 'default_allow_sub_kegiatan', 'judul' => 'Sub Kegiatan', 'format' => 'ya'],
                ['data' => 'default_allow_rincian_belanja', 'judul' => 'Rincian', 'format' => 'ya'],
                ['data' => 'default_allow_rak', 'judul' => 'RAK', 'format' => 'ya'],
                ['data' => 'sub_tahap_count', 'judul' => 'Sub Tahap', 'format' => 'angka'],
            ],
            'form' => [
                ['nama' => 'kode', 'label' => 'Kode', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6, 'maks' => 30],
                ['nama' => 'urutan', 'label' => 'Urutan', 'tipe' => 'number', 'wajib' => true, 'lebar' => 6, 'bawaan' => 0],
                ['nama' => 'nama_tahap', 'label' => 'Nama tahap', 'tipe' => 'text', 'wajib' => true],
                ['nama' => 'modul', 'label' => 'Modul', 'tipe' => 'select', 'opsi' => TahapService::MODUL, 'wajib' => true],
                ['nama' => 'default_allow_sub_kegiatan', 'label' => 'Bawaan: input sub kegiatan', 'tipe' => 'switch', 'lebar' => 4],
                ['nama' => 'default_allow_rincian_belanja', 'label' => 'Bawaan: input rincian', 'tipe' => 'switch', 'lebar' => 4],
                ['nama' => 'default_allow_rak', 'label' => 'Bawaan: input RAK', 'tipe' => 'switch', 'lebar' => 4],
            ],
            'filter' => [
                ['nama' => 'modul', 'label' => 'Semua modul', 'tipe' => 'select', 'opsi' => TahapService::MODUL],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), ['modul_teks' => TahapService::MODUL[$model->modul]]);
    }
}
