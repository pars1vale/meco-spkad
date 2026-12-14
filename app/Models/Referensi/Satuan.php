<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;

/**
 * Satuan (tanpa tahun anggaran).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Satuan extends Model
{
    protected $table = 'satuan';

    protected $fillable = [
        'nama_satuan',
    ];
}
