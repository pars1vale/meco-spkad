<?php

namespace App\Services\Penganggaran;

use App\Models\Penganggaran\RkaPendapatan;

/** RKA pendapatan (akun 4.x level 6). */
class RkaPendapatanService extends RkaNonBelanjaService
{
    protected function model(): string
    {
        return RkaPendapatan::class;
    }

    protected function jenisAkun(): string
    {
        return 'pendapatan';
    }
}
