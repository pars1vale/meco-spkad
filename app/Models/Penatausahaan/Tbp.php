<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tanda Bukti Pembayaran pendapatan (langkah 12g). */
class Tbp extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'tbp';

    protected $fillable = ['tahun_anggaran', 'id_unit', 'tanggal_tbp', 'nama_penyetor', 'alamat_penyetor', 'cara_bayar', 'uraian', 'total'];

    /** Diubah hanya oleh service (forceFill): nomor_tbp, nomor_urut, status, alasan_batal */

    protected function casts(): array
    {
        return ['tahun_anggaran' => 'integer', 'tanggal_tbp' => 'date', 'total' => 'decimal:2'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(TbpRincian::class, 'id_tbp');
    }

    /** Baris STS yang menyetor TBP ini (STS bukan dibatalkan dicek di service). */
    public function stsRincian(): HasMany
    {
        return $this->hasMany(StsRincian::class, 'id_tbp');
    }
}
