<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bidang urusan (level 2).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class BidangUrusan extends Model
{
    protected $table = 'bidang_urusan';

    protected $fillable = [
        'id_urusan',
        'kode_bidang_urusan',
        'nama_bidang_urusan',
        'active',
        'berlaku_dari',
        'berlaku_sampai',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'berlaku_dari' => 'integer',
            'berlaku_sampai' => 'integer',
        ];
    }

    public function urusan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Urusan::class, 'id_urusan');
    }

    public function program(): HasMany
    {
        return $this->hasMany(\App\Models\Referensi\Program::class, 'id_bidang_urusan');
    }
}
