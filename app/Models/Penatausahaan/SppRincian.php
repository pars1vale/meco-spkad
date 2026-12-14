<?php

namespace App\Models\Penatausahaan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rincian SPP per rincian DPA.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SppRincian extends Model
{
    protected $table = 'spp_rincian';

    protected $fillable = [
        'id_spp',
        'id_dpa_rincian',
        'id_akun',
        'id_rincian_akar',
        'uraian',
        'nilai',
    ];

    protected function casts(): array
    {
        return [
            'nilai' => 'decimal:2',
        ];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun');
    }

    public function dpaRincian(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Dpa\DpaRincian::class, 'id_dpa_rincian');
    }

    public function rincianAkar(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaRincian::class, 'id_rincian_akar');
    }

    public function spp(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Spp::class, 'id_spp');
    }
}
