<?php

namespace App\Http\Controllers\Referensi;

use App\Services\Referensi\MappingKemiskinanService;
use App\Services\Referensi\MappingSubKegiatanService;

class MappingKemiskinanController extends MappingSubKegiatanController
{
    protected string $route = 'referensi.mapping-kemiskinan';

    protected string $judul = 'Mapping Sub Kegiatan – Kemiskinan';

    protected string $routeLabel = 'referensi.kemiskinan-label.opsi';

    public function mapping(): MappingSubKegiatanService
    {
        return app(MappingKemiskinanService::class);
    }
}
