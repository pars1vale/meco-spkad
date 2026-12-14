<?php

namespace App\Models\Referensi;

use Illuminate\Database\Eloquent\Model;

/**
 * Jabatan pengelola keuangan (PA, KPA, PPK_SKPD, PPTK, BP_*, PPKD, BUD, KUASA_BUD).
 *
 * Dihasilkan dari skema migrasi 2026_12_14; relasi hasMany ditulis manual.
 */
class Jabatan extends Model
{
    /**
     * Jabatan yang dirujuk kode program (penandatangan dokumen, unit_pejabat). Kode tidak dapat diubah/dihapus.
     * PPK dan PPK-SKPD dijabat satu orang -> satu jabatan PPK_SKPD (keputusan 14-12-2026).
     */
    public const SISTEM = [
        'PA' => 'Pengguna Anggaran',
        'KPA' => 'Kuasa Pengguna Anggaran',
        'PPK_SKPD' => 'Pejabat Penatausahaan Keuangan SKPD',
        'PPTK' => 'Pejabat Pelaksana Teknis Kegiatan',
        'BP_PENGELUARAN' => 'Bendahara Pengeluaran',
        'BP_PENERIMAAN' => 'Bendahara Penerimaan',
        'PPKD' => 'Pejabat Pengelola Keuangan Daerah',
        'BUD' => 'Bendahara Umum Daerah',
        'KUASA_BUD' => 'Kuasa Bendahara Umum Daerah',
    ];

    protected $table = 'jabatan';

    protected $fillable = [
        'kode',
        'nama_jabatan',
    ];
}
