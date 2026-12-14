<?php

namespace App\Models\Kepegawaian;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pejabat pengelola keuangan per unit (sumber penandatangan dokumen).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class UnitPejabat extends Model
{
    use HasTahunAnggaran, HasAksesUnit;

    protected $table = 'unit_pejabat';

    protected $fillable = [
        'id_unit',
        'id_pegawai',
        'id_jabatan',
        'tahun_anggaran',
        'berlaku_mulai',
        'berlaku_selesai',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'berlaku_mulai' => 'date',
            'berlaku_selesai' => 'date',
        ];
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Referensi\Jabatan::class, 'id_jabatan');
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Kepegawaian\Pegawai::class, 'id_pegawai');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }
}
