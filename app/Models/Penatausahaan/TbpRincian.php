<?php

namespace App\Models\Penatausahaan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rincian TBP per rekening pendapatan DPA. */
class TbpRincian extends Model
{
    protected $table = 'tbp_rincian';

    protected $fillable = ['id_tbp', 'id_dpa_rincian', 'id_akun', 'uraian', 'nilai'];

    protected function casts(): array
    {
        return ['nilai' => 'decimal:2'];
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
