<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Surat Pertanggungjawaban (UP/GU, TU).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Spj extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'spj';

    protected $fillable = [
        'tahun_anggaran',
        'id_unit',
        'jenis',
        'periode_awal',
        'periode_akhir',
        'total_spj',
    ];

    /** Diubah hanya oleh service (forceFill): nomor_spj, nomor_urut, status, tanggal_pengesahan */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'periode_awal' => 'date',
            'periode_akhir' => 'date',
            'total_spj' => 'decimal:2',
            'tanggal_pengesahan' => 'date',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(\App\Models\Penatausahaan\SpjRincian::class, 'id_spj');
    }
}
