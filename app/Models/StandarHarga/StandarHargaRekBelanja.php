<?php

namespace App\Models\StandarHarga;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemetaan standar harga ke akun belanja yang boleh dipakai.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class StandarHargaRekBelanja extends Model
{
    protected $table = 'standar_harga_rek_belanja';

    protected $fillable = [
        'id_standar_harga',
        'id_akun',
    ];

    public function akun(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun');
    }

    public function standarHarga(): BelongsTo
    {
        return $this->belongsTo(\App\Models\StandarHarga\StandarHarga::class, 'id_standar_harga');
    }
}
