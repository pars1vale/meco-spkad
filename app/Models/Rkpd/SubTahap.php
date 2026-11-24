<?php

namespace App\Models\Rkpd;

use Illuminate\Database\Eloquent\Model;

class SubTahap extends Model
{
    protected $table = 'sub_tahap';

    protected $fillable = ['id_tahap', 'nama_sub_tahap'];

    public function tahap()
    {
        return $this->belongsTo(Tahap::class, 'id_tahap');
    }

    public function jadwals()
    {
        return $this->hasMany(Jadwal::class, 'id_sub_tahap');
    }
}