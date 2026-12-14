<?php

namespace App\Http\Controllers\Referensi;

use App\Services\Referensi\MappingSpmService;
use App\Services\Referensi\MappingSubKegiatanService;

class MappingSpmController extends MappingSubKegiatanController
{
    protected string $route = 'referensi.mapping-spm';

    protected string $judul = 'Mapping Sub Kegiatan – SPM';

    protected string $routeLabel = 'referensi.spm-label.opsi';

    public function mapping(): MappingSubKegiatanService
    {
        return app(MappingSpmService::class);
    }
}
