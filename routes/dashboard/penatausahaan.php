<?php

use App\Http\Controllers\Penatausahaan\BankController;
use App\Http\Controllers\Penatausahaan\BesaranUpController;
use App\Http\Controllers\Penatausahaan\DashboardPenatausahaanController;
use App\Http\Controllers\Penatausahaan\JenisRkudController;
use App\Http\Controllers\Penatausahaan\KasDaerah;
use App\Http\Controllers\Penatausahaan\KontrakController;
use App\Http\Controllers\Penatausahaan\PihakKetigaController;
use App\Http\Controllers\Penatausahaan\RekeningSkpdController;
use App\Http\Controllers\Penatausahaan\RkudController;
use App\Http\Controllers\Penatausahaan\PenerimaanStsController;
use App\Http\Controllers\Penatausahaan\PengesahanSpjController;
use App\Http\Controllers\Penatausahaan\SisaPaguController;
use App\Http\Controllers\Penatausahaan\Sp2dController;
use App\Http\Controllers\Penatausahaan\SpjController;
use App\Http\Controllers\Penatausahaan\SpmController;
use App\Http\Controllers\Penatausahaan\SppController;
use App\Http\Controllers\Penatausahaan\StsController;
use App\Http\Controllers\Penatausahaan\StsPengembalianController;
use App\Http\Controllers\Penatausahaan\PenerimaanPembiayaanController;
use App\Http\Controllers\Penatausahaan\TbpController;
use App\Http\Controllers\Penatausahaan\VerifikasiSppController;
use Illuminate\Support\Facades\Route;

// Langkah 11 Data Penatausahaan (docs/RENCANA_MENU_FITUR_ROLE.md §4.6).
// Nama route ditulis lengkap (tanpa ->name() grup) karena Route::masterData() menambahkan awalan namanya sendiri.
Route::prefix('penatausahaan')->group(function () {
    // 13a Dashboard Penatausahaan (F00)
    Route::get('dashboard', [DashboardPenatausahaanController::class, 'index'])->middleware('permission:penatausahaan.view')->name('penatausahaan.dashboard');

    // 11a Bank & RKUD (kas-daerah.view / .edit). Pilihan bank juga dipakai form rekening SKPD & pihak ketiga.
    Route::get('kas-daerah/bank/pilihan', [BankController::class, 'pilihan'])
        ->middleware('permission:kas-daerah.view|rekening-skpd.view|pihak-ketiga.view')->name('penatausahaan.kas-daerah.bank.pilihan');
    Route::masterData('kas-daerah/bank', BankController::class, 'penatausahaan.kas-daerah.bank', KasDaerah::IZIN);
    Route::masterData('kas-daerah/jenis-rkud', JenisRkudController::class, 'penatausahaan.kas-daerah.jenis-rkud', KasDaerah::IZIN);
    Route::masterData('kas-daerah/rkud', RkudController::class, 'penatausahaan.kas-daerah.rkud', KasDaerah::IZIN);

    // 11b Rekening SKPD & Besaran UP
    Route::post('rekening-skpd/salin', [RekeningSkpdController::class, 'salin'])->middleware('permission:rekening-skpd.edit')->name('penatausahaan.rekening-skpd.salin');
    Route::masterData('rekening-skpd', RekeningSkpdController::class, 'penatausahaan.rekening-skpd',
        ['view' => 'rekening-skpd.view', 'create' => 'rekening-skpd.edit', 'edit' => 'rekening-skpd.edit', 'delete' => 'rekening-skpd.edit']);
    Route::masterData('besaran-up', BesaranUpController::class, 'penatausahaan.besaran-up',
        ['view' => 'besaran-up.view', 'create' => 'besaran-up.edit', 'edit' => 'besaran-up.edit', 'delete' => 'besaran-up.edit']);

    // 11c Pihak Ketiga (F12) & 11d Kontrak (F13)
    Route::masterData('pihak-ketiga', PihakKetigaController::class, 'penatausahaan.pihak-ketiga', 'pihak-ketiga');
    Route::get('kontrak/sub-kegiatan', [KontrakController::class, 'subKegiatan'])->middleware('permission:kontrak.view')->name('penatausahaan.kontrak.sub-kegiatan');
    Route::masterData('kontrak', KontrakController::class, 'penatausahaan.kontrak', 'kontrak');

    // 12a Sisa pagu per rincian DPA aktif (modal F03; dipakai SPP, SPJ, monitoring F15)
    Route::get('sisa-pagu/rincian', [SisaPaguController::class, 'rincian'])
        ->middleware('permission:spp.create|spp.edit|spj.create|spj.edit|monitoring-pagu.view')->name('penatausahaan.sisa-pagu.rincian');

    // 12b SPP (F01–F04). Permission tiap aksi alur dicek lagi DokumenWorkflowService.
    Route::prefix('spp/verifikasi')->controller(VerifikasiSppController::class)->middleware('permission:spp.verifikasi')->group(function () {
        Route::get('/', 'index')->name('penatausahaan.spp.verifikasi.index');
        Route::get('data', 'data')->name('penatausahaan.spp.verifikasi.data');
    });
    Route::prefix('spp')->controller(SppController::class)->group(function () {
        Route::get('opsi-spd', 'opsiSpd')->middleware('permission:spp.create|spp.edit')->name('penatausahaan.spp.opsi-spd');
        Route::get('opsi-spj', 'opsiSpj')->middleware('permission:spp.create|spp.edit')->name('penatausahaan.spp.opsi-spj');
        Route::get('{id}/rincian', 'rincian')->whereNumber('id')->middleware('permission:spp.view')->name('penatausahaan.spp.rincian');
        Route::put('{id}/rincian', 'simpanRincian')->whereNumber('id')->middleware('permission:spp.edit')->name('penatausahaan.spp.rincian.simpan');
        Route::put('{id}/potongan', 'simpanPotongan')->whereNumber('id')->middleware('permission:spp.edit')->name('penatausahaan.spp.potongan.simpan');
        Route::post('{id}/aksi/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'ajukan|verifikasi|setujui|tolak|batal')
            ->middleware('permission:spp.ajukan|spp.verifikasi|spp.batal')->name('penatausahaan.spp.aksi');
    });
    Route::masterData('spp', SppController::class, 'penatausahaan.spp', 'spp');

    // 12c SPM (F05–F06): PPK-SKPD menyiapkan, PA/KPA kirim ke BUD / kembalikan, batal. Permission aksi dicek lagi DokumenWorkflowService.
    Route::prefix('spm')->controller(SpmController::class)->group(function () {
        Route::get('opsi-spp', 'opsiSpp')->middleware('permission:spm.create')->name('penatausahaan.spm.opsi-spp');
        Route::get('{id}/rincian', 'rincian')->whereNumber('id')->middleware('permission:spm.view')->name('penatausahaan.spm.rincian');
        Route::post('{id}/aksi/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'kirim-bud|kembalikan|terima|tolak|batal')
            ->middleware('permission:spm.kirim-bud|spm.kembalikan|spm.terima-bud|spm.batal')->name('penatausahaan.spm.aksi');
    });
    Route::masterData('spm', SpmController::class, 'penatausahaan.spm', ['view' => 'spm.view', 'create' => 'spm.create', 'edit' => 'spm.edit', 'delete' => 'spm.edit']);

    // 12d SP2D (F07–F08c): antrian SPM (terima/tolak lewat aksi SPM), terbitkan (store), cairkan, batal. Tidak ada ubah/hapus.
    Route::prefix('sp2d')->controller(Sp2dController::class)->group(function () {
        Route::get('opsi-spm', 'opsiSpm')->middleware('permission:sp2d.terbitkan')->name('penatausahaan.sp2d.opsi-spm');
        Route::get('{id}/rincian', 'rincian')->whereNumber('id')->middleware('permission:sp2d.view')->name('penatausahaan.sp2d.rincian');
        Route::post('{id}/aksi/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'cairkan|batal')
            ->middleware('permission:sp2d.cairkan|sp2d.batal')->name('penatausahaan.sp2d.aksi');
    });
    Route::masterData('sp2d', Sp2dController::class, 'penatausahaan.sp2d', Sp2dController::IZIN);

    // 12e SPJ (F09–F11): bendahara menyusun bukti & mengajukan, PPK-SKPD mengesahkan / menolak. Permission aksi dicek lagi DokumenWorkflowService.
    Route::prefix('spj/pengesahan')->controller(PengesahanSpjController::class)->middleware('permission:spj.sahkan')->group(function () {
        Route::get('/', 'index')->name('penatausahaan.spj.pengesahan.index');
        Route::get('data', 'data')->name('penatausahaan.spj.pengesahan.data');
    });
    Route::prefix('spj')->controller(SpjController::class)->group(function () {
        Route::get('{id}/rincian', 'rincian')->whereNumber('id')->middleware('permission:spj.view')->name('penatausahaan.spj.rincian');
        Route::put('{id}/rincian', 'simpanRincian')->whereNumber('id')->middleware('permission:spj.edit')->name('penatausahaan.spj.rincian.simpan');
        Route::post('{id}/aksi/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'ajukan|sahkan|tolak')
            ->middleware('permission:spj.ajukan|spj.sahkan')->name('penatausahaan.spj.aksi');
    });
    Route::masterData('spj', SpjController::class, 'penatausahaan.spj', SpjController::IZIN);

    // 12g2 TBP (P01): bendahara penerimaan mencatat penerimaan pendapatan per rekening DPA pendapatan, menerbitkan / membatalkan.
    Route::prefix('tbp')->controller(TbpController::class)->group(function () {
        Route::get('{id}/rincian', 'rincian')->whereNumber('id')->middleware('permission:tbp.view')->name('penatausahaan.tbp.rincian');
        Route::put('{id}/rincian', 'simpanRincian')->whereNumber('id')->middleware('permission:tbp.edit')->name('penatausahaan.tbp.rincian.simpan');
        Route::post('{id}/aksi/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'terbitkan|batal')
            ->middleware('permission:tbp.terbitkan|tbp.batal')->name('penatausahaan.tbp.aksi');
    });
    Route::masterData('tbp', TbpController::class, 'penatausahaan.tbp', TbpController::IZIN);

    // 12g3 STS (P02–P03): bendahara penerimaan menyetor TBP ke RKUD; Kuasa BUD menerima / menolak (Penerimaan Kas).
    // Halaman rincian & route aksi dipakai semua jenis STS; permission per jenis dicek lagi oleh StsService.
    Route::prefix('sts/penerimaan')->controller(PenerimaanStsController::class)->middleware('permission:sts.terima')->group(function () {
        Route::get('/', 'index')->name('penatausahaan.sts.penerimaan.index');
        Route::get('data', 'data')->name('penatausahaan.sts.penerimaan.data');
    });
    Route::prefix('sts')->controller(StsController::class)->group(function () {
        Route::get('{id}/rincian', 'rincian')->whereNumber('id')->middleware('permission:sts.view')->name('penatausahaan.sts.rincian');
        Route::put('{id}/tbp', 'simpanTbp')->whereNumber('id')->middleware('permission:sts.edit')->name('penatausahaan.sts.tbp.simpan');
        Route::put('{id}/pengembalian', 'simpanPengembalian')->whereNumber('id')->middleware('permission:sts-pengembalian.edit')->name('penatausahaan.sts.pengembalian.simpan');
        Route::post('{id}/aksi/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'ajukan|terima|tolak|batal')
            ->middleware('permission:sts.ajukan|sts-pengembalian.ajukan|sts.terima')->name('penatausahaan.sts.aksi');
    });
    Route::masterData('sts', StsController::class, 'penatausahaan.sts', StsController::IZIN);
    // 12g4 STS pengembalian (P04): bendahara pengeluaran menyetor sisa UP/TU & contra pos.
    Route::masterData('sts-pengembalian', StsPengembalianController::class, 'penatausahaan.sts-pengembalian', StsPengembalianController::IZIN);

    // 12h2 Penerimaan Pembiayaan (PB01): Kuasa BUD mencatat & mengajukan, BUD mengesahkan / menolak / membatalkan.
    Route::post('penerimaan-pembiayaan/{id}/aksi/{aksi}', [PenerimaanPembiayaanController::class, 'aksi'])->whereNumber('id')->where('aksi', 'ajukan|sahkan|tolak|batal')
        ->middleware('permission:penerimaan-pembiayaan.ajukan|penerimaan-pembiayaan.sahkan')->name('penatausahaan.penerimaan-pembiayaan.aksi');
    Route::masterData('penerimaan-pembiayaan', PenerimaanPembiayaanController::class, 'penatausahaan.penerimaan-pembiayaan', PenerimaanPembiayaanController::IZIN);
});
