<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rekening bendahara SKPD per tahun.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class RekeningSkpd extends Model
{
    use HasTahunAnggaran, HasAksesUnit;

    protected $table = 'rekening_skpd';

    protected $fillable = [
        'tahun_anggaran',
        'id_unit',
        'jenis',
        'id_bank',
        'no_rekening',
        'nama_rekening',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Bank::class, 'id_bank');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }
}
