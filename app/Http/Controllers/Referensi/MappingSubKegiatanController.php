<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\MappingSubKegiatanRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\MappingSubKegiatanService;
use App\Services\Referensi\Nomenklatur\SubKegiatanService;
use Illuminate\Database\Eloquent\Model;

abstract class MappingSubKegiatanController extends MasterDataController
{
    protected string|array $izin = 'referensi';

    protected string $judul;

    /** Route pilihan label, mis. 'referensi.spm-label.opsi' */
    protected string $routeLabel;

    abstract public function mapping(): MappingSubKegiatanService;

    protected function service(): MasterDataService
    {
        return $this->mapping();
    }

    protected function request(): string
    {
        return MappingSubKegiatanRequest::class;
    }

    protected function tampilan(): array
    {
        $kolomLabel = $this->mapping()->kolomLabel();

        return [
            'judul' => $this->judul,
            'breadcrumb' => ['Referensi', $this->judul],
            'ukuran_modal' => 'mw-800px',
            'kolom' => [
                ['data' => 'kode_sub', 'judul' => 'Kode Sub Kegiatan', 'urut' => 'sub_kegiatan.kode_lengkap', 'format' => 'kode', 'lebar' => '150px'],
                ['data' => 'nama_sub', 'judul' => 'Sub Kegiatan', 'urut' => 'sub_kegiatan.nama_sub_kegiatan', 'lebar' => '250px'],
                ['data' => 'label_teks', 'judul' => 'Label', 'lebar' => '250px'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif'],
            ],
            'form' => [
                ['nama' => $kolomLabel, 'label' => 'Label', 'tipe' => 'select-ajax', 'sumber' => $this->routeLabel, 'wajib' => true],
                ['nama' => 'id_sub_kegiatan', 'label' => 'Sub kegiatan', 'tipe' => 'select-ajax', 'sumber' => 'referensi.sub-kegiatan.opsi', 'wajib' => true],
                ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true],
            ],
            'filter' => [
                ['nama' => 'label', 'label' => 'Semua label', 'tipe' => 'select-ajax', 'sumber' => $this->routeLabel],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        $label = $model->getRelationValue($this->mapping()->relasiLabel());

        return array_merge(parent::baris($model), [
            'kode_sub' => $model->subKegiatan->kode_lengkap,
            'nama_sub' => $model->subKegiatan->nama_sub_kegiatan,
            'label_teks' => $label ? app($this->mapping()->serviceLabel())->label($label) : null,
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        $label = $model->getRelationValue($this->mapping()->relasiLabel());

        return [
            $this->mapping()->kolomLabel() => $label ? app($this->mapping()->serviceLabel())->label($label) : null,
            'id_sub_kegiatan' => app(SubKegiatanService::class)->label($model->subKegiatan),
        ];
    }
}
