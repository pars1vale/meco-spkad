<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Surat Perintah Membayar (1:1 SPP). Disiapkan PPK-SKPD, ditandatangani & dikirim PA/KPA.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Spm extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'spm';

    protected $fillable = [
        'tahun_anggaran',
        'id_unit',
        'id_spp',
        'jenis',
        'tanggal_spm',
        'nilai_spm',
        'nilai_potongan',
        'nilai_bersih',
    ];

    /** Diubah hanya oleh service (forceFill): alasan_tolak, nomor_spm, nomor_urut, status */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'tanggal_spm' => 'date',
            'nilai_spm' => 'decimal:2',
            'nilai_potongan' => 'decimal:2',
            'nilai_bersih' => 'decimal:2',
        ];
    }

    public function spp(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Spp::class, 'id_spp');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    /** Semua SP2D atas SPM ini, termasuk yang dibatalkan. */
    public function sp2d(): HasMany
    {
        return $this->hasMany(\App\Models\Penatausahaan\Sp2d::class, 'id_spm');
    }

    /** SP2D yang belum dibatalkan (paling banyak satu, dijaga Sp2dService). */
    public function sp2dAktif(): HasOne
    {
        return $this->hasOne(\App\Models\Penatausahaan\Sp2d::class, 'id_spm')->where('status', '!=', 'dibatalkan');
    }
}
