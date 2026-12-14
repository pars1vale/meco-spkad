<?php

namespace App\Models\Organisasi;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bidang urusan yang diampu unit (level 1..3).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class UnitBidangUrusan extends Model
{
    use HasTahunAnggaran, HasAksesUnit;

    protected $table = 'unit_bidang_urusan';

    protected $fillable = [
        'id_unit',
        'id_bidang_urusan',
        'tahun_anggaran',
        'level',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
        ];
    }

    public function bidangUrusan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\BidangUrusan::class, 'id_bidang_urusan');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }
}
