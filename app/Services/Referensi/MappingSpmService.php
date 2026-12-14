<?php

namespace App\Services\Referensi;

use App\Models\Referensi\MappingSpmSubkegiatan;

class MappingSpmService extends MappingSubKegiatanService
{
    protected function model(): string
    {
        return MappingSpmSubkegiatan::class;
    }

    public function kolomLabel(): string
    {
        return 'id_spm_label';
    }

    public function relasiLabel(): string
    {
        return 'spmLabel';
    }

    public function serviceLabel(): string
    {
        return SpmLabelService::class;
    }
}
