<?php

namespace App\Services\Referensi\Nomenklatur;

use App\Models\Referensi\Urusan;

class UrusanService extends NomenklaturService
{
    protected function model(): string
    {
        return Urusan::class;
    }

    public function definisi(): array
    {
        return ['kode' => 'kode_urusan', 'nama' => 'nama_urusan'];
    }
}
