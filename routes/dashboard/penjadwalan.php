<?php

use App\Http\Controllers\Penjadwalan\DokumenPenetapanController;
use App\Http\Controllers\Penjadwalan\JadwalController;
use App\Http\Controllers\Penjadwalan\JadwalUnitController;
use App\Http\Controllers\Penjadwalan\PeriodeRpjmdController;
use App\Http\Controllers\Penjadwalan\SubTahapController;
use App\Http\Controllers\Penjadwalan\TahapController;
use Illuminate\Support\Facades\Route;

// Permission: jadwal.* dan dokumen-penetapan.* (docs/RENCANA_MENU_FITUR_ROLE.md §4.8)
Route::prefix('penjadwalan')->group(function () {
    Route::masterData('tahap', TahapController::class, 'penjadwalan.tahap', 'jadwal');
    Route::masterData('sub-tahap', SubTahapController::class, 'penjadwalan.sub-tahap', 'jadwal');
    Route::masterData('periode-rpjmd', PeriodeRpjmdController::class, 'penjadwalan.periode-rpjmd', 'jadwal');

    Route::masterData('jadwal', JadwalController::class, 'penjadwalan.jadwal', 'jadwal');
    Route::post('jadwal/{id}/status/{aksi}', [JadwalController::class, 'status'])->whereNumber('id')
        ->middleware('permission:jadwal.ubah-status')->name('penjadwalan.jadwal.status');
    Route::post('jadwal/{id}/dpa-aktif', [JadwalController::class, 'dpaAktif'])->whereNumber('id')
        ->middleware('permission:jadwal.set-dpa-aktif')->name('penjadwalan.jadwal.dpa-aktif');

    Route::masterData('jadwal-unit', JadwalUnitController::class, 'penjadwalan.jadwal-unit', JadwalUnitController::IZIN);
    Route::get('jadwal-unit/opsi-unit', [JadwalUnitController::class, 'opsiUnit'])
        ->middleware('permission:jadwal.perpanjangan-unit')->name('penjadwalan.jadwal-unit.opsi-unit');

    Route::masterData('dokumen-penetapan', DokumenPenetapanController::class, 'penjadwalan.dokumen-penetapan', DokumenPenetapanController::IZIN);
    Route::get('dokumen-penetapan/{id}/unduh', [DokumenPenetapanController::class, 'unduh'])->whereNumber('id')
        ->middleware('permission:dokumen-penetapan.view')->name('penjadwalan.dokumen-penetapan.unduh');
});
