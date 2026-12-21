<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Bypass kontrol intern untuk super-admin (lingkungan uji)
    |--------------------------------------------------------------------------
    |
    | Bila true, akun ber-role super-admin boleh menjalankan alur dokumen tanpa:
    |  - tertaut pegawai aktif (approval_log mencatat akun pelaku saja),
    |  - pemisahan tugas (membuat/mengajukan lalu memverifikasi/mengesahkan sendiri),
    |  - menjabat BUD / Kuasa BUD saat otorisasi SPD & penerbitan SP2D (penandatangan diambil dari
    |    pejabat BUD / Kuasa BUD aktif yang tercatat).
    | Setiap aksi yang melewati kontrol ditandai di approval_log.kontrol_dilewati.
    |
    | TIDAK PERNAH aktif bila APP_ENV=production (lihat User::bypassKontrol()). Bawaan: mati.
    */
    'admin_bypass_kontrol' => (bool) env('ADMIN_BYPASS_KONTROL', false),
];
