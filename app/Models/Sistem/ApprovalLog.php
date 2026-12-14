<?php

namespace App\Models\Sistem;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Riwayat transisi status dokumen (polimorfik).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class ApprovalLog extends Model
{
    protected $table = 'approval_log';

    public $timestamps = false;

    protected $fillable = [
        'dokumen_type',
        'dokumen_id',
        'langkah',
        'status_dari',
        'status_ke',
        'id_pegawai',
        'waktu',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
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
