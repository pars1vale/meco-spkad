<?php

namespace App\Models\Penjadwalan;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perda/Perkada penetapan per jadwal.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class DokumenPenetapan extends Model
{
    use HasAudit;

    protected $table = 'dokumen_penetapan';

    protected $fillable = [
        'id_jadwal',
        'jenis',
        'nomor',
        'tanggal',
        'file_path',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Jadwal::class, 'id_jadwal');
    }
}
