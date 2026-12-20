<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Surat Perintah Pencairan Dana (satu SP2D aktif per SPM; yang dibatalkan tetap tersimpan).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Sp2d extends Model
{
    use HasAudit, HasTahunAnggaran, HasDokumenWorkflow;

    protected $table = 'sp2d';

    protected $fillable = [
        'tahun_anggaran',
        'id_spm',
        'id_unit_bud',
        'id_rkud',
        'id_pihak_ketiga',
        'id_rekening_skpd',
        'tanggal_sp2d',
        'nilai_brutto',
        'nilai_potongan',
        'nilai_netto',
    ];

    /** Diubah hanya oleh service (forceFill): alasan_batal, no_ref_bank, nomor_sp2d, nomor_urut, status, tanggal_cair */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'tanggal_sp2d' => 'date',
            'tanggal_cair' => 'date',
            'nilai_brutto' => 'decimal:2',
            'nilai_potongan' => 'decimal:2',
            'nilai_netto' => 'decimal:2',
        ];
    }

    public function pihakKetiga(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\PihakKetiga::class, 'id_pihak_ketiga');
    }

    public function rekeningSkpd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\RekeningSkpd::class, 'id_rekening_skpd');
    }

    public function rkud(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Rkud::class, 'id_rkud');
    }

    public function spm(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Spm::class, 'id_spm');
    }

    public function penandatangan(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(\App\Models\Sistem\DokumenPenandatangan::class, 'dokumen');
    }

    public function unitBud(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit_bud');
    }
}
