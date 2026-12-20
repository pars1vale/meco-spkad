<?php

/*
|--------------------------------------------------------------------------
| Alur status dokumen (docs/RENCANA_MENU_FITUR_ROLE.md §5)
|--------------------------------------------------------------------------
|
| Dibaca oleh App\Services\Sistem\DokumenWorkflowService. Kunci tingkat atas = alias morph map
| (sama dengan approval_log.dokumen_type).
|
| Per dokumen:
|   status_edit   status di mana isi dokumen masih boleh diubah (dicek oleh service modul lewat bolehDiubah())
|   kolom_alasan  kolom tempat alasan tolak/batal ikut disimpan (selain di approval_log.catatan), atau null
|   aksi          daftar transisi:
|     dari         status asal yang diizinkan; [null] = aksi pembuatan (dipanggil lewat catatPembuatan())
|     ke           status tujuan
|     permission   satu permission atau array (cukup punya salah satu)
|     alasan       true = catatan wajib diisi (tolak, batal, kembalikan)
|     pisah_tugas  true = pelaku tidak boleh pembuat dokumen / pegawai yang mengajukannya
|     nomor        momen penomoran (penomoran.diberikan_saat) yang dilayani transisi ini. Nomor diberikan bila
|                  dokumen belum bernomor dan format F17 tahun itu memakai salah satu momen ini. Transisi
|                  akhir sengaja mencantumkan momen-momen sebelumnya sebagai jaring pengaman.
*/

$alurAnggaran = fn (\Closure $modul, ?string $kolomAlasan = null) => [
    'status_edit' => ['draft', 'ditolak'],
    'kolom_alasan' => $kolomAlasan,
    'aksi' => [
        'ajukan' => ['dari' => ['draft', 'ditolak'], 'ke' => 'diajukan', 'permission' => $modul('ajukan')],
        'verifikasi' => ['dari' => ['diajukan'], 'ke' => 'verifikasi_tapd', 'permission' => $modul('verifikasi'), 'pisah_tugas' => true],
        'validasi' => ['dari' => ['verifikasi_tapd'], 'ke' => 'divalidasi', 'permission' => $modul('verifikasi'), 'pisah_tugas' => true],
        'tolak' => ['dari' => ['diajukan', 'verifikasi_tapd'], 'ke' => 'ditolak', 'permission' => $modul('verifikasi'), 'alasan' => true, 'pisah_tugas' => true],
        'tetapkan' => ['dari' => ['divalidasi'], 'ke' => 'ditetapkan', 'permission' => 'penetapan.tetapkan'],
        'kunci' => ['dari' => ['ditetapkan'], 'ke' => 'dikunci', 'permission' => 'penetapan.tetapkan'],
    ],
];

return [

    // Renja & RKA belanja berada pada baris sub_keg_bl yang sama; keduanya boleh menggerakkan status.
    'sub_keg_bl' => $alurAnggaran(fn ($aksi) => ["renja.$aksi", "rka-belanja.$aksi"]),

    'rka_pendapatan' => $alurAnggaran(fn ($aksi) => "rka-pendapatan.$aksi"),

    'rka_pembiayaan' => $alurAnggaran(fn ($aksi) => "rka-pembiayaan.$aksi"),

    'dpa' => [
        'status_edit' => ['draft'],
        'kolom_alasan' => null,
        'aksi' => [
            'ajukan' => ['dari' => ['draft'], 'ke' => 'diajukan', 'permission' => 'dpa.ajukan'],
            'verifikasi' => ['dari' => ['diajukan'], 'ke' => 'verifikasi_tapd', 'permission' => 'dpa.verifikasi', 'pisah_tugas' => true],
            // enum dpa tidak punya 'ditolak': dokumen dikembalikan ke draft, alasan di approval_log
            'kembalikan' => ['dari' => ['diajukan', 'verifikasi_tapd'], 'ke' => 'draft', 'permission' => 'dpa.verifikasi', 'alasan' => true],
            'sahkan' => ['dari' => ['verifikasi_tapd'], 'ke' => 'disahkan_bud', 'permission' => 'dpa.sahkan', 'pisah_tugas' => true],
            'kunci' => ['dari' => ['disahkan_bud'], 'ke' => 'dikunci', 'permission' => 'dpa.kunci'],
        ],
    ],

    'spd' => [
        'status_edit' => ['draft'],
        'kolom_alasan' => null,
        'aksi' => [
            'ajukan' => ['dari' => ['draft'], 'ke' => 'diajukan', 'permission' => 'spd.ajukan', 'nomor' => ['ajukan']],
            'kembalikan' => ['dari' => ['diajukan'], 'ke' => 'draft', 'permission' => 'spd.otorisasi', 'alasan' => true],
            'otorisasi' => ['dari' => ['diajukan'], 'ke' => 'diotorisasi_bud', 'permission' => 'spd.otorisasi', 'pisah_tugas' => true, 'nomor' => ['simpan', 'ajukan', 'otorisasi', 'terbit']],
            'kunci' => ['dari' => ['diotorisasi_bud'], 'ke' => 'dikunci', 'permission' => 'spd.otorisasi'],
            'batal' => ['dari' => ['draft', 'diajukan', 'diotorisasi_bud', 'dikunci'], 'ke' => 'dibatalkan', 'permission' => 'spd.batal', 'alasan' => true],
        ],
    ],

    'spp' => [
        'status_edit' => ['draft', 'ditolak'],
        'kolom_alasan' => 'alasan_tolak',
        'aksi' => [
            'ajukan' => ['dari' => ['draft', 'ditolak'], 'ke' => 'diajukan', 'permission' => 'spp.ajukan', 'nomor' => ['ajukan']],
            'verifikasi' => ['dari' => ['diajukan'], 'ke' => 'diverifikasi_ppk', 'permission' => 'spp.verifikasi', 'pisah_tugas' => true],
            'setujui' => ['dari' => ['diverifikasi_ppk'], 'ke' => 'disetujui', 'permission' => 'spp.verifikasi', 'pisah_tugas' => true, 'nomor' => ['simpan', 'ajukan', 'otorisasi', 'terbit']],
            'tolak' => ['dari' => ['diajukan', 'diverifikasi_ppk'], 'ke' => 'ditolak', 'permission' => 'spp.verifikasi', 'alasan' => true, 'pisah_tugas' => true],
            // SPP disetujui yang sudah punya SPM tidak boleh dibatalkan: dicek SppService lewat parameter $cek
            'batal' => ['dari' => ['draft', 'diajukan', 'diverifikasi_ppk', 'ditolak', 'disetujui'], 'ke' => 'dibatalkan', 'permission' => 'spp.batal', 'alasan' => true],
        ],
    ],

    // PPK-SKPD menyiapkan (spm.create/edit, status tetap draft); PA/KPA memverifikasi, menandatangani & mengirim.
    'spm' => [
        'status_edit' => ['draft'],
        'kolom_alasan' => 'alasan_tolak',
        'aksi' => [
            'kirim-bud' => ['dari' => ['draft'], 'ke' => 'diajukan_ke_bud', 'permission' => 'spm.kirim-bud', 'pisah_tugas' => true, 'nomor' => ['ajukan', 'otorisasi']],
            'kembalikan' => ['dari' => ['draft'], 'ke' => 'draft', 'permission' => 'spm.kembalikan', 'alasan' => true],
            'terima' => ['dari' => ['diajukan_ke_bud'], 'ke' => 'diterima_bud', 'permission' => 'spm.terima-bud', 'nomor' => ['simpan', 'ajukan', 'otorisasi', 'terbit']],
            // diterima_bud: hanya bila SP2D-nya dibatalkan (tanpa SP2D aktif), dicek Sp2dService/SpmService
            'tolak' => ['dari' => ['diajukan_ke_bud', 'diterima_bud'], 'ke' => 'ditolak', 'permission' => 'spm.terima-bud', 'alasan' => true],
            'batal' => ['dari' => ['draft', 'ditolak'], 'ke' => 'dibatalkan', 'permission' => 'spm.batal', 'alasan' => true],
        ],
    ],

    // SP2D langsung lahir berstatus 'diterbitkan' (catatPembuatan), nomor diberikan saat itu juga.
    'sp2d' => [
        'status_edit' => [],
        'kolom_alasan' => 'alasan_batal',
        'aksi' => [
            'terbitkan' => ['dari' => [null], 'ke' => 'diterbitkan', 'permission' => 'sp2d.terbitkan', 'nomor' => ['simpan', 'ajukan', 'otorisasi', 'terbit']],
            'cairkan' => ['dari' => ['diterbitkan'], 'ke' => 'dicairkan', 'permission' => 'sp2d.cairkan'],
            'batal' => ['dari' => ['diterbitkan'], 'ke' => 'dibatalkan', 'permission' => 'sp2d.batal', 'alasan' => true],
        ],
    ],

    'spj' => [
        'status_edit' => ['draft', 'ditolak'],
        'kolom_alasan' => null,
        'aksi' => [
            'ajukan' => ['dari' => ['draft', 'ditolak'], 'ke' => 'diajukan', 'permission' => 'spj.ajukan', 'nomor' => ['ajukan']],
            'sahkan' => ['dari' => ['diajukan'], 'ke' => 'disahkan_ppk', 'permission' => 'spj.sahkan', 'pisah_tugas' => true, 'nomor' => ['simpan', 'ajukan', 'otorisasi', 'terbit']],
            'tolak' => ['dari' => ['diajukan'], 'ke' => 'ditolak', 'permission' => 'spj.sahkan', 'alasan' => true, 'pisah_tugas' => true],
        ],
    ],

    // Langkah 12g: penatausahaan penerimaan
    'tbp' => [
        'status_edit' => ['draft'],
        'kolom_alasan' => 'alasan_batal',
        'aksi' => [
            'terbitkan' => ['dari' => ['draft'], 'ke' => 'diterbitkan', 'permission' => 'tbp.terbitkan', 'nomor' => ['simpan', 'ajukan', 'otorisasi', 'terbit']],
            'batal' => ['dari' => ['diterbitkan'], 'ke' => 'dibatalkan', 'permission' => 'tbp.batal', 'alasan' => true],
        ],
    ],

    'sts' => [
        'status_edit' => ['draft', 'ditolak'],
        'kolom_alasan' => 'alasan_tolak',
        'aksi' => [
            'ajukan' => ['dari' => ['draft', 'ditolak'], 'ke' => 'diajukan', 'permission' => ['sts.ajukan', 'sts-pengembalian.ajukan'], 'nomor' => ['simpan', 'ajukan']],
            'terima' => ['dari' => ['diajukan'], 'ke' => 'diterima_bud', 'permission' => 'sts.terima', 'pisah_tugas' => true, 'nomor' => ['simpan', 'ajukan', 'otorisasi', 'terbit']],
            'tolak' => ['dari' => ['diajukan'], 'ke' => 'ditolak', 'permission' => 'sts.terima', 'alasan' => true, 'pisah_tugas' => true],
            'batal' => ['dari' => ['ditolak'], 'ke' => 'dibatalkan', 'permission' => ['sts.ajukan', 'sts-pengembalian.ajukan'], 'alasan' => true],
        ],
    ],

    // Penerimaan pembiayaan (langkah 12h): Kuasa BUD mencatat & mengajukan, BUD mengesahkan (= realisasi).
    'penerimaan_pembiayaan' => [
        'status_edit' => ['draft', 'ditolak'],
        'kolom_alasan' => 'alasan',
        'aksi' => [
            'ajukan' => ['dari' => ['draft', 'ditolak'], 'ke' => 'diajukan', 'permission' => 'penerimaan-pembiayaan.ajukan', 'nomor' => ['simpan', 'ajukan']],
            'sahkan' => ['dari' => ['diajukan'], 'ke' => 'disahkan', 'permission' => 'penerimaan-pembiayaan.sahkan', 'pisah_tugas' => true, 'nomor' => ['simpan', 'ajukan', 'otorisasi', 'terbit']],
            'tolak' => ['dari' => ['diajukan'], 'ke' => 'ditolak', 'permission' => 'penerimaan-pembiayaan.sahkan', 'alasan' => true, 'pisah_tugas' => true],
            'batal' => ['dari' => ['draft', 'ditolak', 'disahkan'], 'ke' => 'dibatalkan', 'permission' => 'penerimaan-pembiayaan.sahkan', 'alasan' => true],
        ],
    ],

    // AKPD (langkah 12i): seluruhnya di tangan Kuasa BUD / BUD; tanpa pemisahan tugas karena di banyak daerah
    // satu pejabat yang membuka, mengunci dan memvalidasi. Nilai hanya diubah saat dibuka.
    'akpd' => [
        'status_edit' => ['dibuka'],
        'kolom_alasan' => 'alasan',
        'aksi' => [
            'buka' => ['dari' => [null], 'ke' => 'dibuka', 'permission' => 'akpd.buka'],
            'kunci' => ['dari' => ['dibuka'], 'ke' => 'dikunci', 'permission' => 'akpd.kunci'],
            'buka-ulang' => ['dari' => ['dikunci'], 'ke' => 'dibuka', 'permission' => 'akpd.buka', 'alasan' => true],
            'validasi' => ['dari' => ['dikunci'], 'ke' => 'divalidasi', 'permission' => 'akpd.validasi'],
            'batal-validasi' => ['dari' => ['divalidasi'], 'ke' => 'dibuka', 'permission' => 'akpd.validasi', 'alasan' => true],
        ],
    ],

];
