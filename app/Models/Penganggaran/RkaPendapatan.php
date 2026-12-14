<?php

namespace App\Models\Penganggaran;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * RKA pendapatan.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class RkaPendapatan extends Model
{
    use HasAudit, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'rka_pendapatan';

    protected $fillable = [
        'id_jadwal',
        'id_unit',
        'id_akun',
        'id_sumber_dana',
        'uraian',
        'keterangan',
        'nilai',
    ];

    /** Diubah hanya oleh service (forceFill): status */

    protected function casts(): array
    {
        return [
            'nilai' => 'decimal:2',
        ];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Akun::class, 'id_akun');
    }

    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Jadwal::class, 'id_jadwal');
    }

    public function sumberDana(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\SumberDana::class, 'id_sumber_dana');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }
}
