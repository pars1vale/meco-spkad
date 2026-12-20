<?php

namespace App\Models\Spd;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rencana kas AKPD per rincian DPA per bulan. */
class AkpdRincian extends Model
{
    protected $table = 'akpd_rincian';

    protected $fillable = ['id_akpd', 'id_dpa_rincian', 'bulan', 'nilai'];

    protected function casts(): array
    {
        return ['bulan' => 'integer', 'nilai' => 'decimal:2'];
    }

    public function akpd(): BelongsTo
    {
        return $this->belongsTo(Akpd::class, 'id_akpd');
    }

    public function dpaRincian(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Dpa\DpaRincian::class, 'id_dpa_rincian');
    }
}
