<?php

namespace App\Models\StandarHarga;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kelompok standar harga.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class KelompokStandarHarga extends Model
{
    protected $table = 'kelompok_standar_harga';

    protected $fillable = [
        'kode_kel_standar_harga',
        'nama_kel_standar_harga',
    ];

    public function standarHarga(): HasMany
    {
        return $this->hasMany(\App\Models\StandarHarga\StandarHarga::class, 'id_kel_standar_harga');
    }
}
