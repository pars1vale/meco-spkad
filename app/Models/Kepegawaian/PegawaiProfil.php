<?php

namespace App\Models\Kepegawaian;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Identitas pegawai (NIK & NPWP terenkripsi).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class PegawaiProfil extends Model
{
    protected $table = 'pegawai_profil';

    protected $fillable = [
        'id_pangkat_golongan',
        'nip',
        'nama',
        'nik',
        'npwp',
        'alamat',
        'tanggal_lahir',
    ];

    protected function casts(): array
    {
        return [
            'nik' => 'encrypted',
            'npwp' => 'encrypted',
            'tanggal_lahir' => 'date',
        ];
    }

    public function pangkatGolongan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\PangkatGolongan::class, 'id_pangkat_golongan');
    }

    public function pegawai(): HasMany
    {
        return $this->hasMany(\App\Models\Kepegawaian\Pegawai::class, 'id_pegawai_profil');
    }

    public function user(): HasOne
    {
        return $this->hasOne(\App\Models\User::class, 'id_pegawai_profil');
    }
}
