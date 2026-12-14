<?php

namespace Database\Seeders;

use App\Models\Penjadwalan\Tahap;
use App\Models\Referensi\Jabatan;
use App\Models\Spd\PenerbitanSpd;
use App\Models\Spd\PeriodeSpd;
use Illuminate\Database\Seeder;

/**
 * Data referensi yang dibutuhkan alur sistem.
 *
 * Memakai firstOrCreate berdasarkan kode/nama: data hanya dibuat bila belum ada.
 * Perubahan lewat menu (nama tahap, urutan, default allow_*, dst.) TIDAK ditimpa saat seeder dijalankan ulang.
 * Kode tahap & kode jabatan dipakai oleh kode program; ubah nama boleh, ubah kode jangan.
 */
class ReferensiSistemSeeder extends Seeder
{
    public function run(): void
    {
        $this->jabatan();
        $this->tahap();
        $this->kebijakanSpd();
    }

    private function jabatan(): void
    {
        // PPK dan PPK-SKPD dijabat satu orang -> satu jabatan PPK_SKPD (keputusan 14-12-2026)
        $data = [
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

        foreach ($data as $kode => $nama) {
            Jabatan::firstOrCreate(['kode' => $kode], ['nama_jabatan' => $nama]);
        }
    }

    private function tahap(): void
    {
        // [kode, nama, modul, urutan, allow_sub_kegiatan, allow_rincian_belanja, allow_rak]
        $data = [
            ['RKPD', 'RKPD', 'RKPD', 1, false, false, false],
            ['RENJA', 'Renja', 'RENJA', 2, true, false, false],
            ['MURNI', 'APBD Murni', 'ANGGARAN', 3, true, true, true],
            ['PERGESERAN', 'Pergeseran', 'ANGGARAN', 4, false, true, true],
            ['PERUBAHAN', 'APBD Perubahan', 'ANGGARAN', 5, true, true, true],
            ['PENATAUSAHAAN', 'Penatausahaan', 'PENATAUSAHAAN', 6, false, false, false],
        ];

        foreach ($data as [$kode, $nama, $modul, $urutan, $subKeg, $rincian, $rak]) {
            Tahap::firstOrCreate(['kode' => $kode], [
                'nama_tahap' => $nama,
                'modul' => $modul,
                'urutan' => $urutan,
                'default_allow_sub_kegiatan' => $subKeg,
                'default_allow_rincian_belanja' => $rincian,
                'default_allow_rak' => $rak,
            ]);
        }
    }

    private function kebijakanSpd(): void
    {
        foreach (['Bulan', 'Triwulan', 'Semester'] as $nama) {
            PeriodeSpd::firstOrCreate(['nama_periode_spd' => $nama]);
        }

        foreach (['Per SKPD', 'Per Program', 'Per Kegiatan', 'Per Sub Kegiatan', 'Per Rekening'] as $nama) {
            PenerbitanSpd::firstOrCreate(['nama_penerbitan_spd' => $nama]);
        }
    }
}
