<?php

namespace App\Models\Penjadwalan;

use App\Models\Concerns\HasAksesUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perpanjangan waktu jadwal per unit.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class JadwalUnit extends Model
{
    use HasAksesUnit;

    protected $table = 'jadwal_unit';

    protected $fillable = [
        'id_jadwal',
        'id_unit',
        'waktu_selesai_override',
        'alasan',
    ];

    protected function casts(): array
    {
        return [
            'waktu_selesai_override' => 'datetime',
        ];
    }

    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Jadwal::class, 'id_jadwal');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }
}
