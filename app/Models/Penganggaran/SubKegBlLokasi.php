<?php

namespace App\Models\Penganggaran;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lokasi sub kegiatan belanja.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SubKegBlLokasi extends Model
{
    protected $table = 'sub_keg_bl_lokasi';

    protected $fillable = [
        'id_sub_keg_bl',
        'id_wilayah',
    ];

    public function subKegBl(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_keg_bl');
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Wilayah::class, 'id_wilayah');
    }
}
