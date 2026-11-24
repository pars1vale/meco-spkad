<?php

namespace App\Models\Rkpd;

use Illuminate\Database\Eloquent\Model;

class PeriodeRpjmd extends Model
{
    protected $table = 'periode_rpjmd';

    protected $fillable = ['tahun_awal', 'tahun_akhir'];

    public function jadwals()
    {
        return $this->hasMany(Jadwal::class, 'id_periode');
    }

    public function getLabelAttribute()
    {
        return $this->tahun_awal . ' - ' . $this->tahun_akhir;
    }
}