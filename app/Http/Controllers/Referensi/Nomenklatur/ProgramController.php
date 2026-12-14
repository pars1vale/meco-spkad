<?php

namespace App\Http\Controllers\Referensi\Nomenklatur;

use App\Services\Referensi\Nomenklatur\ProgramService;
use App\Services\Referensi\Nomenklatur\BidangUrusanService;
use App\Services\Referensi\Nomenklatur\NomenklaturService;

class ProgramController extends NomenklaturController
{
    protected string $route = 'referensi.program';

    protected string $judul = 'Program';

    protected ?string $routeInduk = 'referensi.bidang-urusan.opsi';

    public function nomenklatur(): NomenklaturService
    {
        return app(ProgramService::class);
    }

    protected function serviceInduk(): string
    {
        return BidangUrusanService::class;
    }
}
