<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Wilayah hierarkis (daerah > distrik/kecamatan > kampung/kelurahan/desa).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Wilayah extends Model
{
    protected $table = 'wilayah';

    protected $fillable = [
        'id_induk',
        'jenis',
        'kode_wilayah',
        'nama_wilayah',
    ];

    public function induk(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Wilayah::class, 'id_induk');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(\App\Models\Referensi\Wilayah::class, 'id_induk');
    }
}
