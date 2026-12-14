<?php

namespace App\Models\Penatausahaan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rekening kas umum daerah.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Rkud extends Model
{
    protected $table = 'rkud';

    protected $fillable = [
        'id_jenis_rkud',
        'id_bank',
        'nama_rekening',
        'nomor_rekening',
    ];

    public function bank(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Bank::class, 'id_bank');
    }

    public function jenisRkud(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\JenisRkud::class, 'id_jenis_rkud');
    }
}
