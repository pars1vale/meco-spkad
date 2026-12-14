<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kontrak pengadaan (dikelola PPK-SKPD).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Kontrak extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit;

    protected $table = 'kontrak';

    protected $fillable = [
        'tahun_anggaran',
        'id_unit',
        'id_sub_kegiatan',
        'id_pihak_ketiga',
        'nomor_kontrak',
        'tanggal_kontrak',
        'nilai_kontrak',
        'tanggal_mulai',
        'tanggal_selesai',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'tanggal_kontrak' => 'date',
            'nilai_kontrak' => 'decimal:2',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
        ];
    }

    public function pihakKetiga(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\PihakKetiga::class, 'id_pihak_ketiga');
    }

    public function subKegiatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\SubKegiatan::class, 'id_sub_kegiatan');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }
}
