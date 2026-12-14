<?php

namespace App\Models\Penjadwalan;

use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jadwal terpadu (RKPD/Renja/Anggaran/Penatausahaan). allow_* menggerbang input penganggaran; is_dpa_aktif menandai DPA yang dipakai penatausahaan.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Jadwal extends Model
{
    use HasAudit, HasTahunAnggaran;

    protected $table = 'jadwal';

    protected $fillable = [
        'id_tahap',
        'id_sub_tahap',
        'id_periode_rpjmd',
        'id_jadwal_sumber',
        'tahun_anggaran',
        'nama_jadwal',
        'metode_penyusunan',
        'waktu_mulai',
        'waktu_selesai',
        'allow_sub_kegiatan',
        'allow_rincian_belanja',
        'allow_rak',
    ];

    /** Diubah hanya oleh service (forceFill): is_dpa_aktif, status */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'waktu_mulai' => 'datetime',
            'waktu_selesai' => 'datetime',
            'allow_sub_kegiatan' => 'boolean',
            'allow_rincian_belanja' => 'boolean',
            'allow_rak' => 'boolean',
            'is_dpa_aktif' => 'boolean',
        ];
    }

    public function jadwalSumber(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Jadwal::class, 'id_jadwal_sumber');
    }

    public function periodeRpjmd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\PeriodeRpjmd::class, 'id_periode_rpjmd');
    }

    public function subTahap(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\SubTahap::class, 'id_sub_tahap');
    }

    public function tahap(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Tahap::class, 'id_tahap');
    }

    public function jadwalUnit(): HasMany
    {
        return $this->hasMany(\App\Models\Penjadwalan\JadwalUnit::class, 'id_jadwal');
    }

    public function dokumenPenetapan(): HasMany
    {
        return $this->hasMany(\App\Models\Penjadwalan\DokumenPenetapan::class, 'id_jadwal');
    }

    public function subKegBl(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\SubKegBl::class, 'id_jadwal');
    }

    public function dpa(): HasMany
    {
        return $this->hasMany(\App\Models\Dpa\Dpa::class, 'id_jadwal');
    }

    public function scopeDpaAktif(Builder $query): Builder
    {
        return $query->where('is_dpa_aktif', true);
    }
}
