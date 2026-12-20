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
 * Surat Permintaan Pembayaran (UP/GU/TU/LS).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Spp extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'spp';

    protected $fillable = [
        'tahun_anggaran',
        'id_unit',
        'jenis',
        'tanggal_spp',
        'uraian',
        'nilai_spp',
        'id_spd',
        'id_spj',
        'id_pihak_ketiga',
        'id_kontrak',
        'id_rekening_skpd',
        'dasar_jenis',
        'dasar_nomor',
        'dasar_tanggal',
    ];

    /** Diubah hanya oleh service (forceFill): alasan_tolak, nomor_spp, nomor_urut, status */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'tanggal_spp' => 'date',
            'dasar_tanggal' => 'date',
            'nilai_spp' => 'decimal:2',
        ];
    }

    public function kontrak(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Kontrak::class, 'id_kontrak');
    }

    public function pihakKetiga(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\PihakKetiga::class, 'id_pihak_ketiga');
    }

    public function rekeningSkpd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\RekeningSkpd::class, 'id_rekening_skpd');
    }

    public function spd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Spd\Spd::class, 'id_spd');
    }

    public function spj(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Spj::class, 'id_spj');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(\App\Models\Penatausahaan\SppRincian::class, 'id_spp');
    }

    public function potongan(): HasMany
    {
        return $this->hasMany(\App\Models\Penatausahaan\SppPotongan::class, 'id_spp');
    }

    /** Semua SPM atas SPP ini, termasuk yang dibatalkan (langkah 12c: SPP boleh dibuatkan SPM baru setelah SPM-nya dibatalkan). */
    public function spm(): HasMany
    {
        return $this->hasMany(\App\Models\Penatausahaan\Spm::class, 'id_spp');
    }

    /** SPM yang belum dibatalkan (paling banyak satu, dijaga SpmService). */
    public function spmAktif(): HasOne
    {
        return $this->hasOne(\App\Models\Penatausahaan\Spm::class, 'id_spp')->where('status', '!=', 'dibatalkan');
    }
}
