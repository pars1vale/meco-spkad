<?php

namespace App\Models\Penatausahaan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rincian STS: per rincian TBP (pendapatan), per rincian DPA belanja (contra pos), atau satu baris (sisa UP/TU). */
class StsRincian extends Model
{
    protected $table = 'sts_rincian';

    protected $fillable = ['id_sts', 'id_tbp', 'id_tbp_rincian', 'id_dpa_rincian', 'id_rincian_akar', 'id_akun', 'uraian', 'nilai'];

    protected function casts(): array
    {
        return ['nilai' => 'decimal:2'];
    }

    public function sts(): BelongsTo
    {
        return $this->belongsTo(Sts::class, 'id_sts');
    }

    public function tbp(): BelongsTo
    {
        return $this->belongsTo(Tbp::class, 'id_tbp');
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun');
    }

    public function dpaRincian(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Dpa\DpaRincian::class, 'id_dpa_rincian');
    }
}
