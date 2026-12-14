<?php

namespace App\Models\StandarHarga;

use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Standar harga (SSH/HSPK/ASB/SBU) per tahun.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class StandarHarga extends Model
{
    use HasTahunAnggaran;

    protected $table = 'standar_harga';

    protected $fillable = [
        'id_satuan',
        'id_kel_standar_harga',
        'tahun_anggaran',
        'tipe_standar_harga',
        'kode_standar_harga',
        'nama_standar_harga',
        'jenis_produk',
        'spesifikasi',
        'harga',
        'tkdn',
        'is_pdn',
        'ket_teks',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'harga' => 'decimal:2',
            'tkdn' => 'decimal:2',
            'is_pdn' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function kelompokStandarHarga(): BelongsTo
    {
        return $this->belongsTo(\App\Models\StandarHarga\KelompokStandarHarga::class, 'id_kel_standar_harga');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Satuan::class, 'id_satuan');
    }

    public function rekBelanja(): HasMany
    {
        return $this->hasMany(\App\Models\StandarHarga\StandarHargaRekBelanja::class, 'id_standar_harga');
    }

    public function akunBelanja(): BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Referensi\Akun::class, 'standar_harga_rek_belanja', 'id_standar_harga', 'id_akun')->withTimestamps();
    }
}
