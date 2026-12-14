<?php

namespace App\Http\Controllers\Referensi\Nomenklatur;

use App\Services\Referensi\Nomenklatur\BidangUrusanService;
use App\Services\Referensi\Nomenklatur\UrusanService;
use App\Services\Referensi\Nomenklatur\NomenklaturService;

class BidangUrusanController extends NomenklaturController
{
    protected string $route = 'referensi.bidang-urusan';

    protected string $judul = 'Bidang Urusan';

    protected ?string $routeInduk = 'referensi.urusan.opsi';

    public function nomenklatur(): NomenklaturService
    {
        return app(BidangUrusanService::class);
    }

    protected function serviceInduk(): string
    {
        return UrusanService::class;
    }
}
