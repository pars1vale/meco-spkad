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
        'id_user',
        'waktu',
        'catatan',
        'kontrol_dilewati',
    ];

    /** Label kontrol intern yang dapat dilewati super-admin (config spkad.admin_bypass_kontrol). */
    public const KONTROL = ['pegawai' => 'pegawai aktif', 'pisah_tugas' => 'pemisahan tugas', 'pejabat' => 'pejabat BUD / Kuasa BUD'];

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'id_user');
    }

    /** @return list<string> label kontrol yang dilewati pada langkah ini */
    public function daftarDilewati(): array
    {
        return array_values(array_map(fn ($k) => self::KONTROL[$k] ?? $k, array_filter(explode(',', (string) $this->kontrol_dilewati))));
    }

    public function dokumen(): MorphTo
    {
        return $this->morphTo('dokumen', 'dokumen_type', 'dokumen_id');
    }
}
