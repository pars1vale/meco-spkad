<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\LabelPrioritasRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\LabelPrioritasService;
use App\Services\Referensi\WilayahService;
use Illuminate\Database\Eloquent\Model;

class LabelPrioritasController extends MasterDataController
{
    protected string $route = 'referensi.label-prioritas';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(LabelPrioritasService::class);
    }

    protected function request(): string
    {
        return LabelPrioritasRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Label Prioritas',
            'breadcrumb' => ['Referensi', 'Label Prioritas'],
            'kolom' => [
                ['data' => 'nama_label', 'judul' => 'Nama Label', 'urut' => 'nama_label', 'lebar' => '300px'],
                ['data' => 'level_teks', 'judul' => 'Tingkat', 'urut' => 'level'],
                ['data' => 'wilayah.nama_wilayah', 'judul' => 'Wilayah'],
                ['data' => 'periode', 'judul' => 'Periode', 'urut' => 'tahun_awal'],
            ],
            'form' => [
                ['nama' => 'level', 'label' => 'Tingkat', 'tipe' => 'select', 'opsi' => LabelPrioritasService::LEVEL, 'wajib' => true, 'lebar' => 6],
                ['nama' => 'id_wilayah', 'label' => 'Wilayah', 'tipe' => 'select-ajax', 'sumber' => 'referensi.wilayah.opsi', 'lebar' => 6],
                ['nama' => 'nama_label', 'label' => 'Nama label', 'tipe' => 'textarea', 'wajib' => true],
                ['nama' => 'tahun_awal', 'label' => 'Tahun awal', 'tipe' => 'tahun', 'wajib' => true, 'lebar' => 6, 'bawaan' => session('tahun_anggaran')],
                ['nama' => 'tahun_akhir', 'label' => 'Tahun akhir', 'tipe' => 'tahun', 'lebar' => 6],
            ],
            'filter' => [
                ['nama' => 'level', 'label' => 'Semua tingkat', 'tipe' => 'select', 'opsi' => LabelPrioritasService::LEVEL],
                ['nama' => 'berlaku', 'label' => 'Masa berlaku', 'tipe' => 'select', 'bawaan' => 'tahun',
                    'opsi' => ['tahun' => 'Berlaku TA '.session('tahun_anggaran'), 'semua' => 'Semua tahun']],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'level_teks' => LabelPrioritasService::LEVEL[$model->level],
            'periode' => $model->tahun_awal.' – '.($model->tahun_akhir ?? 'sekarang'),
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return $model->wilayah ? ['id_wilayah' => app(WilayahService::class)->label($model->wilayah)] : [];
    }
}
