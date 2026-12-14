<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kegiatan (level 4).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Kegiatan extends Model
{
    protected $table = 'kegiatan';

    protected $fillable = [
        'id_program',
        'kode_kegiatan',
        'nama_kegiatan',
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

    public function program(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Program::class, 'id_program');
    }

    public function subKegiatan(): HasMany
    {
        return $this->hasMany(\App\Models\Referensi\SubKegiatan::class, 'id_kegiatan');
    }
}
