<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;

/**
 * Jabatan pengelola keuangan (PA, KPA, PPK_SKPD, PPTK, BP_*, PPKD, BUD, KUASA_BUD).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Jabatan extends Model
{
    protected $table = 'jabatan';

    protected $fillable = [
        'kode',
        'nama_jabatan',
    ];
}
