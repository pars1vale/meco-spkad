<?php

namespace App\Http\Controllers\Referensi\Nomenklatur;

use App\Services\Referensi\Nomenklatur\SubKegiatanService;
use App\Services\Referensi\Nomenklatur\KegiatanService;
use App\Services\Referensi\Nomenklatur\NomenklaturService;

class SubKegiatanController extends NomenklaturController
{
    protected string $route = 'referensi.sub-kegiatan';

    protected string $judul = 'Sub Kegiatan';

    protected ?string $routeInduk = 'referensi.kegiatan.opsi';

    public function nomenklatur(): NomenklaturService
    {
        return app(SubKegiatanService::class);
    }

    protected function serviceInduk(): string
    {
        return KegiatanService::class;
    }
}
