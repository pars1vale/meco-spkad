<?php

namespace App\Http\Controllers\Penganggaran;

use App\Services\Penganggaran\RkaNonBelanjaService;
use App\Services\Penganggaran\RkaPendapatanService;

class RkaPendapatanController extends RkaNonBelanjaController
{
    protected string $route = 'penganggaran.rka-pendapatan';

    protected string|array $izin = 'rka-pendapatan';

    protected function modul(): string
    {
        return 'rka-pendapatan';
    }

    protected function judul(): string
    {
        return 'RKA Pendapatan';
    }

    protected function rka(): RkaNonBelanjaService
    {
        return app(RkaPendapatanService::class);
    }
}
