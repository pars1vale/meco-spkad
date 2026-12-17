<?php

use App\Http\Controllers\Penatausahaan\BankController;
use App\Http\Controllers\Penatausahaan\BesaranUpController;
use App\Http\Controllers\Penatausahaan\JenisRkudController;
use App\Http\Controllers\Penatausahaan\KasDaerah;
use App\Http\Controllers\Penatausahaan\KontrakController;
use App\Http\Controllers\Penatausahaan\PihakKetigaController;
use App\Http\Controllers\Penatausahaan\RekeningSkpdController;
use App\Http\Controllers\Penatausahaan\RkudController;
use App\Http\Controllers\Penatausahaan\SisaPaguController;
use Illuminate\Support\Facades\Route;

// Langkah 11 Data Penatausahaan (docs/RENCANA_MENU_FITUR_ROLE.md §4.6).
// Nama route ditulis lengkap (tanpa ->name() grup) karena Route::masterData() menambahkan awalan namanya sendiri.
Route::prefix('penatausahaan')->group(function () {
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
});
