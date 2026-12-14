<?php

namespace App\Models\Penatausahaan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Potongan pajak SPP.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SppPotongan extends Model
{
    protected $table = 'spp_potongan';

    protected $fillable = [
        'id_spp',
        'jenis_pajak',
        'id_akun_potongan',
        'uraian',
        'nilai',
        'kode_billing',
        'ntpn',
        'tanggal_setor',
    ];

    protected function casts(): array
    {
        return [
            'nilai' => 'decimal:2',
            'tanggal_setor' => 'date',
        ];
    }

    public function akunPotongan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun_potongan');
    }

    public function spp(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Spp::class, 'id_spp');
    }
}
