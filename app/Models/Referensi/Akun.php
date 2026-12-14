<?php

namespace App\Models\Referensi;

use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Akun / rekening per tahun anggaran (pohon via id_induk).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Akun extends Model
{
    use HasTahunAnggaran;

    protected $table = 'akun';

    protected $fillable = [
        'id_induk',
        'tahun_anggaran',
        'kode_akun',
        'nama_akun',
        'level',
        'jenis_akun',
        'active',
        'is_bagi_hasil',
        'is_bankeu_khusus',
        'is_bankeu_umum',
        'is_barjas',
        'is_bos',
        'is_btt',
        'is_bunga',
        'is_gaji_asn',
        'is_hibah_barang',
        'is_hibah_uang',
        'is_modal_tanah',
        'is_sosial_barang',
        'is_sosial_uang',
        'is_subsidi',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'active' => 'boolean',
            'is_bagi_hasil' => 'boolean',
            'is_bankeu_khusus' => 'boolean',
            'is_bankeu_umum' => 'boolean',
            'is_barjas' => 'boolean',
            'is_bos' => 'boolean',
            'is_btt' => 'boolean',
            'is_bunga' => 'boolean',
            'is_gaji_asn' => 'boolean',
            'is_hibah_barang' => 'boolean',
            'is_hibah_uang' => 'boolean',
            'is_modal_tanah' => 'boolean',
            'is_sosial_barang' => 'boolean',
            'is_sosial_uang' => 'boolean',
            'is_subsidi' => 'boolean',
        ];
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_induk');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(\App\Models\Referensi\Akun::class, 'id_induk');
    }

    public function standarHarga(): BelongsToMany
    {
        return $this->belongsToMany(\App\Models\StandarHarga\StandarHarga::class, 'standar_harga_rek_belanja', 'id_akun', 'id_standar_harga')->withTimestamps();
    }
}
