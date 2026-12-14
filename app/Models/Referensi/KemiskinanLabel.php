<?php

namespace App\Models\Referensi;

use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Label penanggulangan kemiskinan.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class KemiskinanLabel extends Model
{
    use HasTahunAnggaran;

    protected $table = 'kemiskinan_label';

    protected $fillable = [
        'kelompok_teks',
        'sifat_teks',
        'strategi_teks',
        'tahun_anggaran',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function mapping(): HasMany
    {
        return $this->hasMany(\App\Models\Referensi\MappingKemiskinanSubkegiatan::class, 'id_kemiskinan_label');
    }
}
