<?php

namespace App\Models\Organisasi;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perangkat daerah: SKPD (id_induk NULL) dan sub unit. Pagu unit dihitung, tidak disimpan.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Unit extends Model
{
    use HasTahunAnggaran, HasAksesUnit;

    protected $table = 'unit';

    protected $fillable = [
        'id_induk',
        'tahun_anggaran',
        'kode_unit',
        'nama_unit',
        'posisi',
        'status',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'active' => 'boolean',
            'is_skpd' => 'boolean',
        ];
    }

    public function induk(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_induk');
    }

    public function subUnit(): HasMany
    {
        return $this->hasMany(\App\Models\Organisasi\Unit::class, 'id_induk');
    }

    public function unitBidangUrusan(): HasMany
    {
        return $this->hasMany(\App\Models\Organisasi\UnitBidangUrusan::class, 'id_unit');
    }

    public function pejabat(): HasMany
    {
        return $this->hasMany(\App\Models\Kepegawaian\UnitPejabat::class, 'id_unit');
    }

    public function pegawai(): HasMany
    {
        return $this->hasMany(\App\Models\Kepegawaian\Pegawai::class, 'id_unit');
    }

    /** Unit tidak punya id_unit; aksesnya berdasarkan id unit itu sendiri. */
    public function kolomAksesUnit(): string
    {
        return 'id';
    }
}
