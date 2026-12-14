<?php

namespace App\Models\Spd;

use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kebijakan SPD per tahun anggaran.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class KebijakanSpd extends Model
{
    use HasTahunAnggaran;

    protected $table = 'kebijakan_spd';

    protected $fillable = [
        'tahun_anggaran',
        'id_periode_spd',
        'id_penerbitan_spd',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
        ];
    }

    public function penerbitanSpd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Spd\PenerbitanSpd::class, 'id_penerbitan_spd');
    }

    public function periodeSpd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Spd\PeriodeSpd::class, 'id_periode_spd');
    }
}
