<?php

namespace App\Models\Penatausahaan;

use Illuminate\Database\Eloquent\Model;

/**
 * Bank.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Bank extends Model
{
    protected $table = 'bank';

    protected $fillable = [
        'kode_bank',
        'nama_bank',
    ];
}
