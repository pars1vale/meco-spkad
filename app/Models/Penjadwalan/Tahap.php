<?php

namespace App\Models\Penjadwalan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tahap penjadwalan per modul.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Tahap extends Model
{
    protected $table = 'tahap';

    protected $fillable = [
        'kode',
        'nama_tahap',
        'modul',
        'urutan',
        'default_allow_sub_kegiatan',
        'default_allow_rincian_belanja',
        'default_allow_rak',
    ];

    protected function casts(): array
    {
        return [
            'default_allow_sub_kegiatan' => 'boolean',
            'default_allow_rincian_belanja' => 'boolean',
            'default_allow_rak' => 'boolean',
        ];
    }

    public function subTahap(): HasMany
    {
        return $this->hasMany(\App\Models\Penjadwalan\SubTahap::class, 'id_tahap');
    }
}
