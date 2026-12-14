<?php

namespace App\Models\Penatausahaan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bukti belanja SPJ.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SpjRincian extends Model
{
    protected $table = 'spj_rincian';

    protected $fillable = [
        'id_spj',
        'id_dpa_rincian',
        'id_akun',
        'id_rincian_akar',
        'id_pihak_ketiga',
        'id_spp_pengganti',
        'tanggal_bukti',
        'nomor_bukti',
        'uraian',
        'nilai',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_bukti' => 'date',
            'nilai' => 'decimal:2',
        ];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun');
    }

    public function dpaRincian(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Dpa\DpaRincian::class, 'id_dpa_rincian');
    }

    public function pihakKetiga(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\PihakKetiga::class, 'id_pihak_ketiga');
    }

    public function rincianAkar(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaRincian::class, 'id_rincian_akar');
    }

    public function spj(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Spj::class, 'id_spj');
    }

    public function sppPengganti(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Spp::class, 'id_spp_pengganti');
    }
}
