<?php

use App\Http\Controllers\Laporan\LaporanAnggaranController;
use App\Http\Controllers\Monitoring\RealisasiPembiayaanController;
use App\Http\Controllers\Monitoring\RealisasiPendapatanController;
use App\Http\Controllers\Monitoring\SisaPaguController;
use Illuminate\Support\Facades\Route;

// Langkah 13 Monitoring & Laporan (docs/RENCANA_MENU_FITUR_ROLE.md §4.7).
Route::prefix('monitoring')->group(function () {
    // 13c Monitoring Sisa Pagu (F15)
    Route::get('sisa-pagu', SisaPaguController::class)->middleware('permission:monitoring-pagu.view')->name('monitoring.sisa-pagu');
    // 12g5 Monitoring Realisasi Pendapatan (P05)
    Route::get('realisasi-pendapatan', RealisasiPendapatanController::class)->middleware('permission:monitoring-pendapatan.view')->name('monitoring.realisasi-pendapatan');
    // 12h5 Monitoring Realisasi Pembiayaan (PB03)
    Route::get('realisasi-pembiayaan', RealisasiPembiayaanController::class)->middleware('permission:monitoring-pembiayaan.view')->name('monitoring.realisasi-pembiayaan');
});

Route::prefix('laporan')->group(function () {
    // 13d1 Laporan Anggaran: Rekap APBD (per SKPD / urusan / program / akun / sumber dana / label)
    Route::get('anggaran', LaporanAnggaranController::class)->middleware('permission:laporan-anggaran.view')->name('laporan.anggaran.index');
});
