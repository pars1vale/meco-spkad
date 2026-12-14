<?php

namespace App\Models\Penganggaran;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kelompok (paket/subtitle) rincian RKA.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class RkaKelompok extends Model
{
    use HasAudit;

    protected $table = 'rka_kelompok';

    protected $fillable = [
        'id_sub_keg_bl',
        'id_induk',
        'tipe',
        'urutan',
        'uraian',
    ];

    public function induk(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaKelompok::class, 'id_induk');
    }

    public function subKegBl(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBl::class, 'id_sub_keg_bl');
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\RkaRincian::class, 'id_kelompok');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\RkaKelompok::class, 'id_induk');
    }
}
