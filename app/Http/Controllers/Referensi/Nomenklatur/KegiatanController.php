<?php

namespace App\Http\Controllers\Referensi\Nomenklatur;

use App\Services\Referensi\Nomenklatur\KegiatanService;
use App\Services\Referensi\Nomenklatur\ProgramService;
use App\Services\Referensi\Nomenklatur\NomenklaturService;

class KegiatanController extends NomenklaturController
{
    protected string $route = 'referensi.kegiatan';

    protected string $judul = 'Kegiatan';

    protected ?string $routeInduk = 'referensi.program.opsi';

    public function nomenklatur(): NomenklaturService
    {
        return app(KegiatanService::class);
    }

    protected function serviceInduk(): string
    {
        return ProgramService::class;
    }
}
