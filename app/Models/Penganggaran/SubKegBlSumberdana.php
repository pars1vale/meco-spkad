<?php

namespace App\Models\Penganggaran;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sumber dana sub kegiatan belanja; SUM nominal = pagu.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SubKegBlSumberdana extends Model
{
    protected $table = 'sub_keg_bl_sumberdana';

    protected $fillable = [
        'id_sub_keg_bl',
        'id_sumber_dana',
        'nominal',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'decimal:2',
        ];
    }

    public function subKegBl(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_keg_bl');
    }

    public function sumberDana(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\SumberDana::class, 'id_sumber_dana');
    }
}
