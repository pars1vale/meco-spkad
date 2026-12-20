<?php

namespace App\Models\Penatausahaan;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penerimaan pembiayaan (akun 6.1, termasuk SiLPA) per rekening DPA pembiayaan (langkah 12h). */
class PenerimaanPembiayaan extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'penerimaan_pembiayaan';

    protected $fillable = ['tahun_anggaran', 'id_unit', 'id_dpa_rincian', 'id_akun', 'tanggal', 'id_rkud', 'no_ref_bank', 'uraian', 'nilai',
        'dasar_jenis', 'dasar_nomor', 'dasar_tanggal'];

    /** Diubah hanya oleh service (forceFill): nomor, nomor_urut, status, alasan */

    protected function casts(): array
    {
        return ['tahun_anggaran' => 'integer', 'tanggal' => 'date', 'dasar_tanggal' => 'date', 'nilai' => 'decimal:2'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun');
    }

    public function dpaRincian(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Dpa\DpaRincian::class, 'id_dpa_rincian');
    }

    public function rkud(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penatausahaan\Rkud::class, 'id_rkud');
    }
}
