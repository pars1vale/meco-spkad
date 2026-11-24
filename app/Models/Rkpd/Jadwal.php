<?php

namespace App\Models\Rkpd;

use Illuminate\Database\Eloquent\Model;

class Jadwal extends Model
{
    protected $table = 'jadwal';

    protected $fillable = [
        'id_tahun_anggaran',
        'id_periode',
        'id_tahap',
        'id_sub_tahap',
        'id_jadwal_sumber',
        'nama_jadwal',
        'metode_penyusunan',
        'waktu_mulai',
        'waktu_selesai',
        'is_locked',
        'allow_sub_kegiatan',
        'allow_rincian_belanja',
        'allow_rak',
        'is_dpa_aktif',
    ];

    protected $casts = [
        'waktu_mulai' => 'datetime',
        'waktu_selesai' => 'datetime',
        'is_locked' => 'boolean',
        'allow_sub_kegiatan' => 'boolean',
        'allow_rincian_belanja' => 'boolean',
        'allow_rak' => 'boolean',
        'is_dpa_aktif' => 'boolean',
    ];

    public function tahunAnggaran()
    {
        return $this->belongsTo(TahunAnggaran::class, 'id_tahun_anggaran');
    }

    public function periode()
    {
        return $this->belongsTo(PeriodeRpjmd::class, 'id_periode');
    }

    public function tahap()
    {
        return $this->belongsTo(Tahap::class, 'id_tahap');
    }

    public function subTahap()
    {
        return $this->belongsTo(SubTahap::class, 'id_sub_tahap');
    }

    // Jadwal asal (self-reference)
    public function jadwalSumber()
    {
        return $this->belongsTo(self::class, 'id_jadwal_sumber');
    }

    // Jadwal-jadwal yang bersumber dari jadwal ini
    public function turunan()
    {
        return $this->hasMany(self::class, 'id_jadwal_sumber');
    }
}