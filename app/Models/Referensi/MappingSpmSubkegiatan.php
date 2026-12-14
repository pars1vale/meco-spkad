<?php

namespace App\Models\Referensi;

use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemetaan label SPM ke sub kegiatan.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class MappingSpmSubkegiatan extends Model
{
    use HasTahunAnggaran;

    protected $table = 'mapping_spm_subkegiatan';

    protected $fillable = [
        'id_spm_label',
        'id_sub_kegiatan',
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

    public function spmLabel(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\SpmLabel::class, 'id_spm_label');
    }

    public function subKegiatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\SubKegiatan::class, 'id_sub_kegiatan');
    }
}
