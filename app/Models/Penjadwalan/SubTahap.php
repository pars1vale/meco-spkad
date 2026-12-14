<?php

namespace App\Models\Penjadwalan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sub tahap penjadwalan.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SubTahap extends Model
{
    protected $table = 'sub_tahap';

    protected $fillable = [
        'id_tahap',
        'nama_sub_tahap',
    ];

    public function tahap(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Tahap::class, 'id_tahap');
    }
}
