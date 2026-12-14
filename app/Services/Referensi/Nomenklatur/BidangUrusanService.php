<?php

namespace App\Services\Referensi\Nomenklatur;

use App\Models\Referensi\BidangUrusan;

class BidangUrusanService extends NomenklaturService
{
    protected function model(): string
    {
        return BidangUrusan::class;
    }

    public function definisi(): array
    {
        return ['kode' => 'kode_bidang_urusan', 'nama' => 'nama_bidang_urusan',
            'induk' => ['fk' => 'id_urusan', 'relasi' => 'urusan', 'model' => \App\Models\Referensi\Urusan::class, 'kode' => 'kode_urusan', 'label' => 'Urusan']];
    }
}
