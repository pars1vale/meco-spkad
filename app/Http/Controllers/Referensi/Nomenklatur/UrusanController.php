<?php

namespace App\Http\Controllers\Referensi\Nomenklatur;

use App\Services\Referensi\Nomenklatur\UrusanService;
use App\Services\Referensi\Nomenklatur\NomenklaturService;

class UrusanController extends NomenklaturController
{
    protected string $route = 'referensi.urusan';

    protected string $judul = 'Urusan';

    public function nomenklatur(): NomenklaturService
    {
        return app(UrusanService::class);
    }
}
