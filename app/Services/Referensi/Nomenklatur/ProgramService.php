<?php

namespace App\Services\Referensi\Nomenklatur;

use App\Models\Referensi\Program;

class ProgramService extends NomenklaturService
{
    protected function model(): string
    {
        return Program::class;
    }

    public function definisi(): array
    {
        return ['kode' => 'kode_program', 'nama' => 'nama_program',
            'induk' => ['fk' => 'id_bidang_urusan', 'relasi' => 'bidangUrusan', 'model' => \App\Models\Referensi\BidangUrusan::class, 'kode' => 'kode_bidang_urusan', 'label' => 'Bidang Urusan']];
    }
}
