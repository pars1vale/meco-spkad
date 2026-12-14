<?php

namespace App\Models\Penganggaran;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rincian RKA belanja. total_harga & volume_total dihitung service; id_rincian_akar = garis versi lintas jadwal.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class RkaRincian extends Model
{
    use HasAudit;

    protected $table = 'rka_rincian';

    protected $fillable = [
        'id_kelompok',
        'id_akun',
        'id_standar_harga',
        'id_sumberdana_subkeg',
        'id_satuan',
        'id_rincian_asal',
        'nama_komponen',
        'spesifikasi_komponen',
        'harga_satuan',
        'ppn_persen',
        'urutan',
        'is_aktif',
    ];

    /** Diubah hanya oleh service (forceFill): id_rincian_akar, total_harga, volume_total */

    protected function casts(): array
    {
        return [
            'volume_total' => 'decimal:4',
            'harga_satuan' => 'decimal:2',
            'ppn_persen' => 'decimal:2',
            'total_harga' => 'decimal:2',
            'is_aktif' => 'boolean',
        ];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun');
    }

    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaKelompok::class, 'id_kelompok');
    }

    public function rincianAkar(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaRincian::class, 'id_rincian_akar');
    }

    public function rincianAsal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\RkaRincian::class, 'id_rincian_asal');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Satuan::class, 'id_satuan');
    }

    public function standarHarga(): BelongsTo
    {
        return $this->belongsTo(\App\Models\StandarHarga\StandarHarga::class, 'id_standar_harga');
    }

    public function sumberdanaSubkeg(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penganggaran\SubKegBlSumberdana::class, 'id_sumberdana_subkeg');
    }

    public function koefisien(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\RkaKoefisien::class, 'id_rincian');
    }

    public function rak(): HasMany
    {
        return $this->hasMany(\App\Models\Penganggaran\RakRincian::class, 'id_rincian');
    }
}
