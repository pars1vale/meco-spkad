<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Surat Tanda Setoran ke RKUD: pendapatan, sisa UP/TU, contra pos (langkah 12g). */
class Sts extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'sts';

    protected $fillable = ['tahun_anggaran', 'id_unit', 'jenis', 'tanggal_sts', 'id_rkud', 'id_rekening_skpd', 'uraian', 'total'];

    /** Diubah hanya oleh service (forceFill): nomor_sts, nomor_urut, status, tanggal_terima, no_ref_bank, alasan_tolak */

    protected function casts(): array
    {
        return ['tahun_anggaran' => 'integer', 'tanggal_sts' => 'date', 'tanggal_terima' => 'date', 'total' => 'decimal:2'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function rkud(): BelongsTo
    {
        return $this->belongsTo(Rkud::class, 'id_rkud');
    }

    public function rekeningSkpd(): BelongsTo
    {
        return $this->belongsTo(RekeningSkpd::class, 'id_rekening_skpd');
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(StsRincian::class, 'id_sts');
    }
}
