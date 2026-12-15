<?php

use App\Http\Controllers\Pengaturan\PegawaiController;
use App\Http\Controllers\Pengaturan\PejabatController;
use App\Http\Controllers\Pengaturan\PenomoranController;
use App\Http\Controllers\Pengaturan\PerangkatDaerahController;
use App\Http\Controllers\Pengaturan\RoleController;
use App\Http\Controllers\Pengaturan\UserController;
use Illuminate\Support\Facades\Route;

// Permission: unit.*, pegawai.*, pejabat.*, penomoran.*, user.*, role.* (docs/RENCANA_MENU_FITUR_ROLE.md §4.10)
Route::prefix('pengaturan')->group(function () {
    // pilihan unit untuk form modul lain: cukup login, hasil dibatasi cakupan unit user
    Route::get('perangkat-daerah/pilihan', [PerangkatDaerahController::class, 'pilihan'])->name('pengaturan.perangkat-daerah.pilihan');
    Route::masterData('perangkat-daerah', PerangkatDaerahController::class, 'pengaturan.perangkat-daerah', 'unit');

    Route::masterData('pegawai', PegawaiController::class, 'pengaturan.pegawai', 'pegawai');
    Route::masterData('pejabat', PejabatController::class, 'pengaturan.pejabat', PejabatController::IZIN);
    Route::masterData('penomoran', PenomoranController::class, 'pengaturan.penomoran', PenomoranController::IZIN);

    Route::masterData('user', UserController::class, 'pengaturan.user', 'user');
    Route::middleware('permission:user.view')->group(function () {
        Route::get('user/opsi-pegawai', [UserController::class, 'opsiPegawai'])->name('pengaturan.user.opsi-pegawai');
        Route::get('user/opsi-role', [UserController::class, 'opsiRole'])->name('pengaturan.user.opsi-role');
    });

    Route::masterData('role', RoleController::class, 'pengaturan.role', 'role');
    Route::middleware('permission:role.edit')->group(function () {
        Route::get('role/{id}/permission', [RoleController::class, 'permission'])->whereNumber('id')->name('pengaturan.role.permission');
        Route::put('role/{id}/permission', [RoleController::class, 'simpanPermission'])->whereNumber('id')->name('pengaturan.role.permission.simpan');
    });
});
