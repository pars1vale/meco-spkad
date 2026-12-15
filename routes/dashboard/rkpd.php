<?php

use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaPembiayaanController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaRekapBelanjaController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaPendapatanController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaSkpdController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('rkpd')->group(function () {
    // Renja & rincian belanja dipindah ke routes/dashboard/penganggaran.php (langkah 8a/8b).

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
