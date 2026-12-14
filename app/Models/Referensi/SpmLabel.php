<?php

namespace App\Models\Referensi;

use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Label Standar Pelayanan Minimal.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SpmLabel extends Model
{
    use HasTahunAnggaran;

    protected $table = 'spm_label';

    protected $fillable = [
        'abjad_spm',
        'spm_teks',
        'kode_layanan',
        'layanan_teks',
        'dashuk_teks',
        'set_prov',
        'is_kab_kota',
        'tahun_anggaran',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'set_prov' => 'boolean',
            'is_kab_kota' => 'boolean',
            'tahun_anggaran' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function mapping(): HasMany
    {
        return $this->hasMany(\App\Models\Referensi\MappingSpmSubkegiatan::class, 'id_spm_label');
    }
}
