<?php

namespace App\Models\Rkpd;

use Illuminate\Database\Eloquent\Model;

class TahunAnggaran extends Model
{
    protected $table = 'tahun_anggaran';

    protected $fillable = ['tahun', 'active'];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function jadwals()
    {
        return $this->hasMany(Jadwal::class, 'id_tahun_anggaran');
    }
}