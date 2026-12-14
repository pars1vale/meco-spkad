<?php

namespace App\Models\Penjadwalan;

use Illuminate\Database\Eloquent\Model;

/**
 * Periode RPJMD.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class PeriodeRpjmd extends Model
{
    protected $table = 'periode_rpjmd';

    protected $fillable = [
        'tahun_awal',
        'tahun_akhir',
    ];

    protected function casts(): array
    {
        return [
            'tahun_awal' => 'integer',
            'tahun_akhir' => 'integer',
        ];
    }
}
