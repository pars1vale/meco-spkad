<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Urusan pemerintahan (level 1 nomenklatur).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Urusan extends Model
{
    protected $table = 'urusan';

    protected $fillable = [
        'kode_urusan',
        'nama_urusan',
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

    public function bidangUrusan(): HasMany
    {
        return $this->hasMany(\App\Models\Referensi\BidangUrusan::class, 'id_urusan');
    }
}
