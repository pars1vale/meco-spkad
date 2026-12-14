<?php

namespace App\Services\Referensi\Nomenklatur;

use App\Models\Referensi\SubKegiatan;

class SubKegiatanService extends NomenklaturService
{
    protected function model(): string
    {
        return SubKegiatan::class;
    }

    public function definisi(): array
    {
        return ['kode' => 'kode_sub_kegiatan', 'kode_lengkap' => 'kode_lengkap', 'nama' => 'nama_sub_kegiatan',
            'induk' => ['fk' => 'id_kegiatan', 'relasi' => 'kegiatan', 'model' => \App\Models\Referensi\Kegiatan::class, 'kode' => 'kode_kegiatan', 'label' => 'Kegiatan']];
    }
}
