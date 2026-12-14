<?php

namespace App\Services\Referensi;

use App\Models\Referensi\MappingKemiskinanSubkegiatan;

class MappingKemiskinanService extends MappingSubKegiatanService
{
    protected function model(): string
    {
        return MappingKemiskinanSubkegiatan::class;
    }

    public function kolomLabel(): string
    {
        return 'id_kemiskinan_label';
    }

    public function relasiLabel(): string
    {
        return 'kemiskinanLabel';
    }

    public function serviceLabel(): string
    {
        return KemiskinanLabelService::class;
    }
}
