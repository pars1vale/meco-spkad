<?php

namespace App\Services\Penganggaran;

use Illuminate\Database\Eloquent\Builder;

/** Daftar RAK: baris Renja + Σ RAK per sub kegiatan. */
class RakDaftarService extends RenjaService
{
    public function query(array $filter = []): Builder
    {
        return parent::query($filter)->selectSub(RakService::subqueryTotal(), 'total_rak');
    }
}
