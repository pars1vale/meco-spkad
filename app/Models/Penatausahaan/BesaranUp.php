<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Besaran uang persediaan per unit per tahun.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class BesaranUp extends Model
{
    use HasTahunAnggaran, HasAksesUnit;

    protected $table = 'besaran_up';

    protected $fillable = [
        'tahun_anggaran',
        'id_unit',
        'besaran_up',
        'besaran_up_kkpd',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'besaran_up' => 'decimal:2',
            'besaran_up_kkpd' => 'decimal:2',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }
}
