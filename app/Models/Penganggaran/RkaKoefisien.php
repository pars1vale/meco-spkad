<?php

namespace App\Models\Penganggaran;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Koefisien volume rincian (urutan 1..4).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class RkaKoefisien extends Model
{
    protected $table = 'rka_koefisien';

    protected $fillable = [
        'id_rincian',
        'urutan',
        'volume',
        'id_satuan',
    ];

    protected function casts(): array
    {
        return [
            'volume' => 'decimal:4',
        ];
    }

    public function rincian(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaRincian::class, 'id_rincian');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Satuan::class, 'id_satuan');
    }
}
