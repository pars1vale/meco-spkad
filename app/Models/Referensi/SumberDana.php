<?php

namespace App\Models\Referensi;

use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;

/**
 * Sumber dana per tahun anggaran.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class SumberDana extends Model
{
    use HasTahunAnggaran;

    protected $table = 'sumber_dana';

    protected $fillable = [
        'tahun_anggaran',
        'kode_dana',
        'nama_dana',
        'sumber_dana',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'active' => 'boolean',
        ];
    }
}
