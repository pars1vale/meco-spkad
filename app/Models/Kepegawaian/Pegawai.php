<?php

namespace App\Models\Kepegawaian;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penempatan pegawai per unit per tahun.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Pegawai extends Model
{
    use HasTahunAnggaran, HasAksesUnit;

    protected $table = 'pegawai';

    protected $fillable = [
        'id_pegawai_profil',
        'id_unit',
        'id_jabatan',
        'id_atasan',
        'tahun_anggaran',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
        ];
    }

    public function atasan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Kepegawaian\Pegawai::class, 'id_atasan');
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Jabatan::class, 'id_jabatan');
    }

    public function pegawaiProfil(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Kepegawaian\PegawaiProfil::class, 'id_pegawai_profil');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function bawahan(): HasMany
    {
        return $this->hasMany(\App\Models\Kepegawaian\Pegawai::class, 'id_atasan');
    }
}
