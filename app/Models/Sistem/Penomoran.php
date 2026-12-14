<?php

namespace App\Models\Sistem;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Counter penomoran dokumen; nomor diberikan dalam transaksi + lockForUpdate.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Penomoran extends Model
{
    use HasTahunAnggaran, HasAksesUnit;

    protected $table = 'penomoran';

    protected $fillable = [
        'tahun_anggaran',
        'jenis_dokumen',
        'cakupan',
        'id_unit',
        'format_nomor',
        'panjang_urut',
        'reset_periode',
        'periode_berjalan',
        'diberikan_saat',
    ];

    /** Diubah hanya oleh service (forceFill): nomor_terakhir */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }
}
