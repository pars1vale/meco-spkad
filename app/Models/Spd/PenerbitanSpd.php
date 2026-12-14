<?php

namespace App\Models\Spd;

use Illuminate\Database\Eloquent\Model;

/**
 * Level penerbitan SPD (per-SKPD s.d. rekening).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class PenerbitanSpd extends Model
{
    protected $table = 'penerbitan_spd';

    protected $fillable = [
        'nama_penerbitan_spd',
    ];
}
