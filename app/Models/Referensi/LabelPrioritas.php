<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Label prioritas pusat/provinsi/kabkota.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class LabelPrioritas extends Model
{
    protected $table = 'label_prioritas';

    protected $fillable = [
        'level',
        'id_wilayah',
        'nama_label',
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

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Wilayah::class, 'id_wilayah');
    }
}
