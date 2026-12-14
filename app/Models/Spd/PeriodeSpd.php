<?php

namespace App\Models\Spd;

use Illuminate\Database\Eloquent\Model;

/**
 * Periode SPD (bulan/triwulan/semester).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class PeriodeSpd extends Model
{
    protected $table = 'periode_spd';

    protected $fillable = [
        'nama_periode_spd',
    ];
}
