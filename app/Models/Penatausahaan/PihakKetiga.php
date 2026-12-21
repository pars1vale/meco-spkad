<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rekanan/pegawai/bendahara penerima pembayaran (NPWP & NIK terenkripsi).
 * Bentuk perorangan / badan usaha; untuk badan usaha kolom nama = nama_badan (nama tampilan dokumen) dan
 * nama_pic = penanggung jawab. Kategori PNS / non-PNS (badan usaha selalu non-PNS).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class PihakKetiga extends Model
{
    use HasAudit;

    protected $table = 'pihak_ketiga';

    protected $fillable = [
        'jenis',
        'bentuk',
        'kategori',
        'nama',
        'nama_badan',
        'nama_pic',
        'telepon',
        'nik',
        'npwp',
        'alamat',
        'id_bank',
        'no_rekening',
        'nama_rekening',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'npwp' => 'encrypted',
            'nik' => 'encrypted',
            'active' => 'boolean',
        ];
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Bank::class, 'id_bank');
    }
}
