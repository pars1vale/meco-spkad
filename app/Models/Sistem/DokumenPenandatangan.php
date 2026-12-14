<?php

namespace App\Models\Sistem;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Snapshot penandatangan dokumen (polimorfik).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class DokumenPenandatangan extends Model
{
    protected $table = 'dokumen_penandatangan';

    protected $fillable = [
        'dokumen_type',
        'dokumen_id',
        'peran',
        'id_pegawai',
        'nama',
        'nip',
        'jabatan',
        'tanggal',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Kepegawaian\Pegawai::class, 'id_pegawai');
    }

    public function dokumen(): MorphTo
    {
        return $this->morphTo('dokumen', 'dokumen_type', 'dokumen_id');
    }
}
