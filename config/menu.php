<?php

/*
|--------------------------------------------------------------------------
| Sidebar (docs/RENCANA_MENU_FITUR_ROLE.md §3)
|--------------------------------------------------------------------------
|
| Dirender oleh resources/views/layouts/sidebar.blade.php lewat App\Support\MenuSidebar.
| Sebuah item tampil bila user memiliki SALAH SATU permission-nya DAN route-nya sudah terdaftar.
| Grup tampil bila minimal satu anaknya tampil. Jadi menu modul yang belum dibangun otomatis
| tersembunyi dan muncul sendiri begitu route-nya ditambahkan.
|
| Kunci item:
|   judul       teks menu
|   route       nama route tujuan
|   permission  string atau array (cukup salah satu)
|   aktif       pola Request::routeIs() untuk menandai aktif; default: route tanpa segmen terakhir + '.*'
|   ikon        (grup / item tingkat atas) kelas Keenicons tanpa awalan 'ki-outline'
|
| Catatan transisi: item yang masih menunjuk route lama (rkpd.*, data_ssh.*, dll.) diganti ke route
| baru saat modulnya direfactor (langkah 7 dst.).
*/

return [

    ['judul' => 'Dashboard', 'ikon' => 'ki-home-2', 'anak' => [
        ['judul' => 'Dashboard Anggaran', 'route' => 'home', 'permission' => 'dashboard.view', 'aktif' => 'home'],
        ['judul' => 'Dashboard Penatausahaan', 'route' => 'penatausahaan.dashboard', 'permission' => 'penatausahaan.view'],
    ]],

    ['judul' => 'Penganggaran', 'ikon' => 'ki-calculator', 'anak' => [
        ['judul' => 'Renja / Sub Kegiatan', 'route' => 'penganggaran.renja.index', 'permission' => 'renja.view'],
        ['judul' => 'RKA Belanja', 'route' => 'penganggaran.rka-belanja.index', 'permission' => 'rka-belanja.view'],
        ['judul' => 'Anggaran Kas (RAK)', 'route' => 'penganggaran.rak.index', 'permission' => 'rak.view'],
        ['judul' => 'RKA Pendapatan', 'route' => 'penganggaran.rka-pendapatan.index', 'permission' => 'rka-pendapatan.view'],
        ['judul' => 'RKA Pembiayaan', 'route' => 'penganggaran.rka-pembiayaan.index', 'permission' => 'rka-pembiayaan.view'],
        ['judul' => 'Verifikasi TAPD', 'route' => 'penganggaran.verifikasi.index', 'permission' => ['renja.verifikasi', 'rka-belanja.verifikasi', 'rka-pendapatan.verifikasi', 'rka-pembiayaan.verifikasi']],
        ['judul' => 'Penetapan Anggaran', 'route' => 'penganggaran.penetapan.index', 'permission' => 'penetapan.tetapkan'],
        ['judul' => 'Rekap & Cetak RKA', 'route' => 'penganggaran.rekap-rka.index', 'permission' => 'rka.cetak'],
    ]],

    ['judul' => 'DPA', 'ikon' => 'ki-document', 'anak' => [
        ['judul' => 'Daftar DPA', 'route' => 'dpa.index', 'permission' => 'dpa.view'],
    ]],

    ['judul' => 'SPD', 'ikon' => 'ki-file-sheet', 'anak' => [
        ['judul' => 'Anggaran Kas Pemda (AKPD)', 'route' => 'spd.akpd.index', 'permission' => 'akpd.view', 'aktif' => ['spd.akpd.index', 'spd.akpd.rincian']],
        ['judul' => 'Kebijakan SPD', 'route' => 'spd.kebijakan.index', 'permission' => 'kebijakan-spd.view'],
        ['judul' => 'Daftar SPD', 'route' => 'spd.index', 'permission' => 'spd.view', 'aktif' => ['spd.index', 'spd.rincian']],
        ['judul' => 'Otorisasi SPD', 'route' => 'spd.otorisasi.index', 'permission' => 'spd.otorisasi'],
    ]],

    ['judul' => 'Penatausahaan Pengeluaran', 'ikon' => 'ki-wallet', 'anak' => [
        ['judul' => 'SPP', 'route' => 'penatausahaan.spp.index', 'permission' => 'spp.view', 'aktif' => ['penatausahaan.spp.index', 'penatausahaan.spp.rincian']],
        ['judul' => 'Verifikasi SPP', 'route' => 'penatausahaan.spp.verifikasi.index', 'permission' => 'spp.verifikasi'],
        ['judul' => 'SPM', 'route' => 'penatausahaan.spm.index', 'permission' => 'spm.view', 'aktif' => ['penatausahaan.spm.index', 'penatausahaan.spm.rincian']],
        ['judul' => 'SP2D', 'route' => 'penatausahaan.sp2d.index', 'permission' => 'sp2d.view', 'aktif' => ['penatausahaan.sp2d.index', 'penatausahaan.sp2d.rincian']],
        ['judul' => 'SPJ', 'route' => 'penatausahaan.spj.index', 'permission' => 'spj.view', 'aktif' => ['penatausahaan.spj.index', 'penatausahaan.spj.rincian']],
        ['judul' => 'Pengesahan SPJ', 'route' => 'penatausahaan.spj.pengesahan.index', 'permission' => 'spj.sahkan'],
        ['judul' => 'STS Pengembalian', 'route' => 'penatausahaan.sts-pengembalian.index', 'permission' => 'sts-pengembalian.view'],
    ]],

    ['judul' => 'Penatausahaan Penerimaan', 'ikon' => 'ki-entrance-left', 'anak' => [
        ['judul' => 'TBP', 'route' => 'penatausahaan.tbp.index', 'permission' => 'tbp.view', 'aktif' => ['penatausahaan.tbp.index', 'penatausahaan.tbp.rincian']],
        ['judul' => 'STS', 'route' => 'penatausahaan.sts.index', 'permission' => 'sts.view', 'aktif' => ['penatausahaan.sts.index', 'penatausahaan.sts.rincian']],
        ['judul' => 'Penerimaan Kas (BUD)', 'route' => 'penatausahaan.sts.penerimaan.index', 'permission' => 'sts.terima'],
    ]],

    ['judul' => 'Penatausahaan Pembiayaan', 'ikon' => 'ki-bank', 'anak' => [
        ['judul' => 'Penerimaan Pembiayaan', 'route' => 'penatausahaan.penerimaan-pembiayaan.index', 'permission' => 'penerimaan-pembiayaan.view',
            'aktif' => ['penatausahaan.penerimaan-pembiayaan.index']],
    ]],

    ['judul' => 'Data Penatausahaan', 'ikon' => 'ki-bank', 'anak' => [
        ['judul' => 'Pihak Ketiga', 'route' => 'penatausahaan.pihak-ketiga.index', 'permission' => 'pihak-ketiga.view'],
        ['judul' => 'Kontrak', 'route' => 'penatausahaan.kontrak.index', 'permission' => 'kontrak.view'],
        ['judul' => 'Rekening SKPD', 'route' => 'penatausahaan.rekening-skpd.index', 'permission' => 'rekening-skpd.view'],
        ['judul' => 'Besaran UP', 'route' => 'penatausahaan.besaran-up.index', 'permission' => 'besaran-up.view'],
        ['judul' => 'Bank', 'route' => 'penatausahaan.kas-daerah.bank.index', 'permission' => 'kas-daerah.view'],
        ['judul' => 'Jenis RKUD', 'route' => 'penatausahaan.kas-daerah.jenis-rkud.index', 'permission' => 'kas-daerah.view'],
        ['judul' => 'Rekening Kas Umum Daerah', 'route' => 'penatausahaan.kas-daerah.rkud.index', 'permission' => 'kas-daerah.view'],
    ]],

    ['judul' => 'Monitoring & Laporan', 'ikon' => 'ki-chart-line-up', 'anak' => [
        ['judul' => 'Monitoring Sisa Pagu', 'route' => 'monitoring.sisa-pagu', 'permission' => 'monitoring-pagu.view'],
        ['judul' => 'Realisasi Pendapatan', 'route' => 'monitoring.realisasi-pendapatan', 'permission' => 'monitoring-pendapatan.view'],
        ['judul' => 'Realisasi Pembiayaan', 'route' => 'monitoring.realisasi-pembiayaan', 'permission' => 'monitoring-pembiayaan.view'],
        ['judul' => 'Laporan Anggaran', 'route' => 'laporan.anggaran.index', 'permission' => 'laporan-anggaran.view'],
        ['judul' => 'Laporan Penatausahaan', 'route' => 'laporan.penatausahaan.index', 'permission' => 'laporan-penatausahaan.view'],
    ]],

    ['judul' => 'Penjadwalan', 'ikon' => 'ki-calendar', 'anak' => [
        ['judul' => 'Jadwal', 'route' => 'penjadwalan.jadwal.index', 'permission' => 'jadwal.view'],
        ['judul' => 'Perpanjangan per Unit', 'route' => 'penjadwalan.jadwal-unit.index', 'permission' => 'jadwal.view'],
        ['judul' => 'Dokumen Penetapan', 'route' => 'penjadwalan.dokumen-penetapan.index', 'permission' => 'dokumen-penetapan.view'],
        ['judul' => 'Tahap', 'route' => 'penjadwalan.tahap.index', 'permission' => 'jadwal.view'],
        ['judul' => 'Sub Tahap', 'route' => 'penjadwalan.sub-tahap.index', 'permission' => 'jadwal.view'],
        ['judul' => 'Periode RPJMD', 'route' => 'penjadwalan.periode-rpjmd.index', 'permission' => 'jadwal.view'],
    ]],

    ['judul' => 'Referensi', 'ikon' => 'ki-pin', 'anak' => [
        ['judul' => 'Urusan', 'route' => 'referensi.urusan.index', 'permission' => 'referensi.view'],
        ['judul' => 'Bidang Urusan', 'route' => 'referensi.bidang-urusan.index', 'permission' => 'referensi.view'],
        ['judul' => 'Program', 'route' => 'referensi.program.index', 'permission' => 'referensi.view'],
        ['judul' => 'Kegiatan', 'route' => 'referensi.kegiatan.index', 'permission' => 'referensi.view'],
        ['judul' => 'Sub Kegiatan', 'route' => 'referensi.sub-kegiatan.index', 'permission' => 'referensi.view'],
        ['judul' => 'Akun / Rekening', 'route' => 'referensi.akun.index', 'permission' => 'referensi.view'],
        ['judul' => 'Sumber Dana', 'route' => 'referensi.sumber-dana.index', 'permission' => 'referensi.view'],
        ['judul' => 'Satuan', 'route' => 'referensi.satuan.index', 'permission' => 'referensi.view'],
        ['judul' => 'Wilayah', 'route' => 'referensi.wilayah.index', 'permission' => 'referensi.view'],
        ['judul' => 'Label Prioritas', 'route' => 'referensi.label-prioritas.index', 'permission' => 'referensi.view'],
        ['judul' => 'Label SPM', 'route' => 'referensi.spm-label.index', 'permission' => 'referensi.view'],
        ['judul' => 'Mapping Sub Kegiatan – SPM', 'route' => 'referensi.mapping-spm.index', 'permission' => 'referensi.view'],
        ['judul' => 'Label Kemiskinan Ekstrem', 'route' => 'referensi.kemiskinan-label.index', 'permission' => 'referensi.view'],
        ['judul' => 'Mapping Sub Kegiatan – Kemiskinan', 'route' => 'referensi.mapping-kemiskinan.index', 'permission' => 'referensi.view'],
        ['judul' => 'Pangkat Golongan', 'route' => 'referensi.pangkat-golongan.index', 'permission' => 'referensi.view'],
        ['judul' => 'Jabatan', 'route' => 'referensi.jabatan.index', 'permission' => 'referensi.view'],
    ]],

    ['judul' => 'Standar Harga', 'ikon' => 'ki-price-tag', 'anak' => [
        ['judul' => 'Kelompok Standar Harga', 'route' => 'standar-harga.kelompok.index', 'permission' => 'standar-harga.view'],
        ['judul' => 'Standar Harga (SSH/HSPK/ASB/SBU)', 'route' => 'standar-harga.item.index', 'permission' => 'standar-harga.view'],
    ]],

    ['judul' => 'Pengaturan', 'ikon' => 'ki-gear', 'anak' => [
        ['judul' => 'Perangkat Daerah', 'route' => 'pengaturan.perangkat-daerah.index', 'permission' => 'unit.view'],
        ['judul' => 'Pegawai', 'route' => 'pengaturan.pegawai.index', 'permission' => 'pegawai.view'],
        ['judul' => 'Pejabat Pengelola Keuangan', 'route' => 'pengaturan.pejabat.index', 'permission' => 'pejabat.view'],
        ['judul' => 'Penomoran Dokumen', 'route' => 'pengaturan.penomoran.index', 'permission' => 'penomoran.view'],
        ['judul' => 'Manajemen User', 'route' => 'pengaturan.user.index', 'permission' => 'user.view'],
        ['judul' => 'Role & Permission', 'route' => 'pengaturan.role.index', 'permission' => 'role.view'],
    ]],

];
