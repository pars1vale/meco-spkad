<?php

namespace App\Models\Dpa;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot rincian DPA; tepat satu sumber (belanja/pendapatan/pembiayaan).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class DpaRincian extends Model
{
    protected $table = 'dpa_rincian';

    protected $fillable = [
        'id_dpa',
        'id_rincian_asal',
        'id_rincian_akar',
        'id_sumberdana_subkeg',
        'id_rka_pendapatan',
        'id_rka_pembiayaan',
        'id_akun',
        'id_satuan',
        'uraian',
        'spesifikasi',
        'volume_total',
        'harga_satuan',
        'ppn_persen',
        'total_harga',
        'urutan',
    ];

    protected function casts(): array
    {
        return [
            'volume_total' => 'decimal:4',
            'harga_satuan' => 'decimal:2',
            'ppn_persen' => 'decimal:2',
            'total_harga' => 'decimal:2',
        ];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun');
    }

    public function dpa(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Dpa\Dpa::class, 'id_dpa');
    }

    public function rincianAkar(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaRincian::class, 'id_rincian_akar');
    }

    public function rincianAsal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaRincian::class, 'id_rincian_asal');
    }

    public function rkaPembiayaan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaPembiayaan::class, 'id_rka_pembiayaan');
    }

    public function rkaPendapatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaPendapatan::class, 'id_rka_pendapatan');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Satuan::class, 'id_satuan');
    }

    public function sumberdanaSubkeg(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBlSumberdana::class, 'id_sumberdana_subkeg');
    }
}
