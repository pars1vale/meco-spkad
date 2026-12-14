<?php

namespace App\Models\Dpa;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * DPA per jenis; belanja per sub_keg_bl.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Dpa extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'dpa';

    protected $fillable = [
        'id_jadwal',
        'tahun_anggaran',
        'id_unit',
        'id_sub_keg_bl',
        'jenis',
        'nomor_dpa',
        'tanggal',
        'total_anggaran',
    ];

    /** Diubah hanya oleh service (forceFill): status, ttd_jabatan, ttd_nama, ttd_nip, ttd_tanggal */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'tanggal' => 'date',
            'total_anggaran' => 'decimal:2',
            'ttd_tanggal' => 'date',
        ];
    }

    public function subKegBl(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_keg_bl');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Jadwal::class, 'id_jadwal');
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(\App\Models\Dpa\DpaRincian::class, 'id_dpa');
    }
}
