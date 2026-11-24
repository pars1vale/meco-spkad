<?php

namespace App\Models\Rkpd;

use Illuminate\Database\Eloquent\Model;

class Tahap extends Model
{
    protected $table = 'tahap';

    protected $fillable = ['nama_tahap', 'modul', 'urutan'];

    public const MODUL = ['RPJMD', 'RENSTRA', 'RKPD', 'RENJA', 'PENGANGGARAN', 'PENATAUSAHAAN'];

    public function subTahaps()
    {
        return $this->hasMany(SubTahap::class, 'id_tahap');
    }

    public function jadwals()
    {
        return $this->hasMany(Jadwal::class, 'id_tahap');
    }
}