<?php

namespace App\Models\Penatausahaan;

use Illuminate\Database\Eloquent\Model;

/**
 * Jenis rekening kas umum daerah.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class JenisRkud extends Model
{
    protected $table = 'jenis_rkud';

    protected $fillable = [
        'kode_jenis_rkud',
        'nama_jenis_rkud',
    ];
}
