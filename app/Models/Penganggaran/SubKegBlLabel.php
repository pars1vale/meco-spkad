<?php

namespace App\Models\Penganggaran;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Label prioritas sub kegiatan belanja.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SubKegBlLabel extends Model
{
    protected $table = 'sub_keg_bl_label';

    protected $fillable = [
        'id_sub_keg_bl',
        'id_label_prioritas',
    ];

    public function labelPrioritas(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\LabelPrioritas::class, 'id_label_prioritas');
    }

    public function subKegBl(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_keg_bl');
    }
}
