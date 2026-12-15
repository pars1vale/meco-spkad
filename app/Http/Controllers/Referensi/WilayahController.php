<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\WilayahRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\WilayahService;
use Illuminate\Database\Eloquent\Model;

class WilayahController extends MasterDataController
{
    protected string $route = 'referensi.wilayah';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(WilayahService::class);
    }

    protected function request(): string
    {
        return WilayahRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Wilayah',
            'breadcrumb' => ['Referensi', 'Wilayah'],
            'kolom' => [
                ['data' => 'kode_wilayah', 'judul' => 'Kode', 'urut' => 'wilayah.kode_wilayah', 'format' => 'kode'],
                ['data' => 'nama_wilayah', 'judul' => 'Nama', 'urut' => 'wilayah.nama_wilayah', 'lebar' => '200px'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'wilayah.jenis'],
                ['data' => 'induk.nama_wilayah', 'judul' => 'Induk'],
            ],
            'form' => [
                ['nama' => 'jenis', 'label' => 'Jenis', 'tipe' => 'select', 'opsi' => WilayahService::JENIS, 'wajib' => true, 'lebar' => 6],
                ['nama' => 'kode_wilayah', 'label' => 'Kode', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6, 'maks' => 30],
                ['nama' => 'id_induk', 'label' => 'Wilayah induk', 'tipe' => 'select-ajax', 'sumber' => 'referensi.wilayah.opsi', 'bantuan' => 'Wajib untuk selain daerah.'],
                ['nama' => 'nama_wilayah', 'label' => 'Nama', 'tipe' => 'text', 'wajib' => true],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => WilayahService::JENIS],
                ['nama' => 'induk', 'label' => 'Semua induk', 'tipe' => 'select-ajax', 'sumber' => 'referensi.wilayah.opsi'],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), ['jenis_teks' => WilayahService::JENIS[$model->jenis]]);
    }

    protected function teksPilihan(Model $model): array
    {
        return $model->induk ? ['id_induk' => $this->service()->label($model->induk)] : [];
    }
}
