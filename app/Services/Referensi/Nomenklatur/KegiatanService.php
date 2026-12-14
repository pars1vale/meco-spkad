<?php

namespace App\Services\Referensi\Nomenklatur;

use App\Models\Referensi\Kegiatan;

class KegiatanService extends NomenklaturService
{
    protected function model(): string
    {
        return Kegiatan::class;
    }

    public function definisi(): array
    {
        return ['kode' => 'kode_kegiatan', 'nama' => 'nama_kegiatan',
            'induk' => ['fk' => 'id_program', 'relasi' => 'program', 'model' => \App\Models\Referensi\Program::class, 'kode' => 'kode_program', 'label' => 'Program']];
    }
}
