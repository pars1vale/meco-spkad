<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sub kegiatan (level 5); kunci bisnis stabil lintas versi jadwal.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SubKegiatan extends Model
{
    protected $table = 'sub_kegiatan';

    protected $fillable = [
        'id_kegiatan',
        'kode_sub_kegiatan',
        'kode_lengkap',
        'nama_sub_kegiatan',
        'active',
        'berlaku_dari',
        'berlaku_sampai',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'berlaku_dari' => 'integer',
            'berlaku_sampai' => 'integer',
        ];
    }

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Kegiatan::class, 'id_kegiatan');
    }

    public function subKegBl(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_kegiatan');
    }
}
