<?php

use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaPembiayaanController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaRekapBelanjaController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaPendapatanController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaSkpdController;
use App\Http\Controllers\Rkpd\RincianBelanjaController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('rkpd')->group(function () {
    // Renja dipindah ke routes/dashboard/penganggaran.php (langkah 8a). Rincian lama menunggu langkah 8b.
    // View Rincian Belanja
    Route::get('/renja/{id}/rincian', [RincianBelanjaController::class, 'index'])->name('renja.rincian');
    // CRUD Rincian
    Route::post('/rincian/store', [RincianBelanjaController::class, 'storerincian'])->name('rincian.store');
    Route::put('/rincian/update/{id}', [RincianBelanjaController::class, 'updateRincian'])->name('rincian.update');
    Route::delete('/rincian/delete/{id}', [RincianBelanjaController::class, 'destroyRincian'])->name('rincian.delete');
    Route::get('/rincian/edit/{id}', [RincianBelanjaController::class, 'editRincian'])->name('rincian.edit');

    // Akun & Detail Akun
    Route::get('/rincian/get-akun', [RincianBelanjaController::class, 'getAkunByJenisBelanja'])->name('rincian.get-akun');
    Route::get('/rincian/get-detail-akun', [RincianBelanjaController::class, 'getDetailAkun'])->name('rincian.get-detail-akun');

    // SSH & Search Komponen
    Route::get('/rincian/get-ssh-data', [RincianBelanjaController::class, 'getSshData'])->name('rincian.get-ssh-data');
    Route::get('/rincian/search-komponen', [RincianBelanjaController::class, 'searchKomponen'])->name('rincian.search-komponen');

    // Paket Belanja
    Route::get('/paket-belanja/list', [RincianBelanjaController::class, 'getPaketBelanjaList'])->name('paket.list');
    Route::post('/paket-belanja/store', [RincianBelanjaController::class, 'storePaketBelanja'])->name('paket.store');
    Route::get('/paket-belanja/detail/{id}', [RincianBelanjaController::class, 'getPaketBelanjaDetail'])->name('paket.detail');
    Route::put('/paket-belanja/update/{id}', [RincianBelanjaController::class, 'updatePaketBelanja'])->name('paket.update');
    Route::delete('/paket-belanja/delete/{id}', [RincianBelanjaController::class, 'deletePaketBelanja'])->name('paket.delete');

    // Mintag (Kategori Belanja)
    Route::get('mintag/list', [RincianBelanjaController::class, 'getMintagList'])->name('mintag.list');
    Route::post('mintag/store', [RincianBelanjaController::class, 'storeMintag'])->name('mintag.store');

    // dokumen anggaran
    Route::middleware('auth')->prefix('dokumen-anggaran')->group(function () {
        Route::get('/rka-skpd', [RkaSkpdController::class, 'index'])->name('rka-skpd.index');
        Route::get('/rka-skpd/{idSkpd}/ttd-default', [RkaSkpdController::class, 'ttdDefault'])->name('rka-skpd.ttd-default');
        Route::get('/rka-skpd/{idSkpd}/cetak', [RkaSkpdController::class, 'cetak'])->name('rka-skpd.cetak');

        Route::get('/rka-pendapatan', [RkaPendapatanController::class, 'index'])->name('rka-pendapatan.index');
        Route::get('/rka-pendapatan/{idSkpd}/ttd-default', [RkaPendapatanController::class, 'ttdDefault'])->name('rka-pendapatan.ttd-default');
        Route::get('/rka-pendapatan/{idSkpd}/cetak', [RkaPendapatanController::class, 'cetak'])->name('rka-pendapatan.cetak');
        Route::get('/rka-pendapatan/{idSkpd}/unduh', [RkaPendapatanController::class, 'unduhPdf'])->name('rka-pendapatan.unduh');

        Route::get('/rka-pembiayaan', [RkaPembiayaanController::class, 'index'])->name('rka-pembiayaan.index');
        Route::get('/rka-pembiayaan/{idSkpd}/ttd-default', [RkaPembiayaanController::class, 'ttdDefault'])->name('rka-pembiayaan.ttd-default');
        Route::get('/rka-pembiayaan/{idSkpd}/cetak', [RkaPembiayaanController::class, 'cetak'])->name('rka-pembiayaan.cetak');
        Route::get('/rka-pembiayaan/{idSkpd}/unduh', [RkaPembiayaanController::class, 'unduhPdf'])->name('rka-pembiayaan.unduh');

        Route::get('/rka-rekap-belanja', [RkaRekapBelanjaController::class, 'index'])->name('rka-rekap-belanja.index');
        Route::get('/rka-rekap-belanja/{idSkpd}/ttd-default', [RkaRekapBelanjaController::class, 'ttdDefault'])->name('rka-rekap-belanja.ttd-default');
        Route::get('/rka-rekap-belanja/{idSkpd}/cetak', [RkaRekapBelanjaController::class, 'cetak'])->name('rka-rekap-belanja.cetak');
        Route::get('/rka-rekap-belanja/{idSkpd}/unduh', [RkaRekapBelanjaController::class, 'unduhPdf'])->name('rka-rekap-belanja.unduh');
    });
});
