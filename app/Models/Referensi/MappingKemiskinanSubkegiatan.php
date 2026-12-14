<?php

namespace App\Models\Referensi;

use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemetaan label kemiskinan ke sub kegiatan.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class MappingKemiskinanSubkegiatan extends Model
{
    use HasTahunAnggaran;

    protected $table = 'mapping_kemiskinan_subkegiatan';

    protected $fillable = [
        'id_kemiskinan_label',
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

    public function kemiskinanLabel(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\KemiskinanLabel::class, 'id_kemiskinan_label');
    }

    public function subKegiatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\SubKegiatan::class, 'id_sub_kegiatan');
    }
}
