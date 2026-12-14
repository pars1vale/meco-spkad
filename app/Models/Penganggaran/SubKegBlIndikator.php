<?php

namespace App\Models\Penganggaran;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Indikator kinerja sub kegiatan belanja.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SubKegBlIndikator extends Model
{
    protected $table = 'sub_keg_bl_indikator';

    protected $fillable = [
        'id_sub_keg_bl',
        'jenis',
        'uraian',
        'id_satuan',
        'target',
    ];

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Satuan::class, 'id_satuan');
    }

    public function subKegBl(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_keg_bl');
    }
}
