<?php

namespace App\Models\Penganggaran;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anggaran kas per bulan per rincian; SUM = total_harga.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class RakRincian extends Model
{
    protected $table = 'rak_rincian';

    protected $fillable = [
        'id_rincian',
        'bulan',
        'nilai',
    ];

    protected function casts(): array
    {
        return [
            'nilai' => 'decimal:2',
        ];
    }

    public function rincian(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaRincian::class, 'id_rincian');
    }
}
