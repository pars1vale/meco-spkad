<?php

namespace App\Models\Spd;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rincian SPD sesuai level penerbitan.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SpdRincian extends Model
{
    protected $table = 'spd_rincian';

    protected $fillable = [
        'id_spd',
        'level',
        'id_program',
        'id_kegiatan',
        'id_sub_keg_bl',
        'id_akun',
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

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Kegiatan::class, 'id_kegiatan');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Program::class, 'id_program');
    }

    public function spd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Spd\Spd::class, 'id_spd');
    }

    public function subKegBl(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_keg_bl');
    }
}
