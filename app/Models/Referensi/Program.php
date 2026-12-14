<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Program (level 3).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Program extends Model
{
    protected $table = 'program';

    protected $fillable = [
        'id_bidang_urusan',
        'kode_program',
        'nama_program',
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

    public function bidangUrusan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\BidangUrusan::class, 'id_bidang_urusan');
    }

    public function kegiatan(): HasMany
    {
        return $this->hasMany(\App\Models\Referensi\Kegiatan::class, 'id_program');
    }
}
