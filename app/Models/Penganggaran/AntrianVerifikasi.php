<?php

namespace App\Models\Penganggaran;

use Illuminate\Database\Eloquent\Model;

/**
 * Baris baca-saja kotak masuk Verifikasi TAPD (langkah 8e): gabungan (UNION) sub_keg_bl, rka_pendapatan,
 * rka_pembiayaan. Tidak punya tabel sendiri; dipakai lewat AntrianVerifikasi::query()->fromSub(..., 'antrian').
 * Identitas dokumen = (jenis, id), jenis = alias morph map.
 */
class AntrianVerifikasi extends Model
{
    protected $table = 'antrian';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $casts = [
        'diajukan_pada' => 'datetime',
    ];

    public function save(array $options = []): bool
    {
        throw new \LogicException('AntrianVerifikasi hanya untuk dibaca.');
    }
}
