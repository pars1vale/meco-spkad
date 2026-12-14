<?php

namespace App\Models\Spd;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Surat Penyediaan Dana. Satu SPD dapat mencakup banyak DPA; hubungan ke DPA lewat rincian.
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Spd extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'spd';

    protected $fillable = [
        'id_jadwal',
        'tahun_anggaran',
        'id_kebijakan_spd',
        'id_unit',
        'tanggal_dibuat',
        'bulan_terbit',
        'jenis_periode',
        'urutan_periode',
        'periode_bulan_awal',
        'periode_bulan_akhir',
    ];

    /** Diubah hanya oleh service (forceFill): id_pegawai_otorisasi, nomor_spd, nomor_urut, status, tanggal_otorisasi, ttd_jabatan, ttd_nama, ttd_nip */

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'tanggal_dibuat' => 'date',
            'tanggal_otorisasi' => 'date',
        ];
    }

    public function kebijakanSpd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Spd\KebijakanSpd::class, 'id_kebijakan_spd');
    }

    public function pegawaiOtorisasi(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Kepegawaian\Pegawai::class, 'id_pegawai_otorisasi');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Jadwal::class, 'id_jadwal');
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(\App\Models\Spd\SpdRincian::class, 'id_spd');
    }
}
