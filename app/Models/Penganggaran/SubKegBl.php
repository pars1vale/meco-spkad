<?php

namespace App\Models\Penganggaran;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Sub kegiatan belanja per (jadwal, unit, sub_kegiatan). pagu_rincian = cache SUM rincian.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SubKegBl extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'sub_keg_bl';

    protected $fillable = [
        'id_jadwal',
        'tahun_anggaran',
        'id_unit',
        'id_sub_kegiatan',
        'id_sub_keg_bl_asal',
        'waktu_pelaksanaan_start',
        'waktu_pelaksanaan_finish',
        'pagu_indikatif',
        'pagu_tahun_lalu',
        'pagu_tahun_depan',
        'pagu_2tahun_depan',
        'kode_bl',
        'kode_sub_bl',
        'active',
    ];

    /** Diubah hanya oleh service (forceFill): pagu_rincian, status */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'pagu_indikatif' => 'decimal:2',
            'pagu_rincian' => 'decimal:2',
            'pagu_tahun_lalu' => 'decimal:2',
            'pagu_tahun_depan' => 'decimal:2',
            'pagu_2tahun_depan' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    public function subKegBlAsal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_keg_bl_asal');
    }

    public function subKegiatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\SubKegiatan::class, 'id_sub_kegiatan');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Jadwal::class, 'id_jadwal');
    }

    public function indikator(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\SubKegBlIndikator::class, 'id_sub_keg_bl');
    }

    public function lokasi(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\SubKegBlLokasi::class, 'id_sub_keg_bl');
    }

    public function sumberdana(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\SubKegBlSumberdana::class, 'id_sub_keg_bl');
    }

    public function label(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\SubKegBlLabel::class, 'id_sub_keg_bl');
    }

    public function kelompok(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\RkaKelompok::class, 'id_sub_keg_bl');
    }

    public function rincian(): HasManyThrough
    {
        return $this->hasManyThrough(\App\Models\Penganggaran\RkaRincian::class, \App\Models\Penganggaran\RkaKelompok::class, 'id_sub_keg_bl', 'id_kelompok');
    }
}
