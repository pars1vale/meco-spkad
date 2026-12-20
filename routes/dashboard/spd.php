<?php

use App\Http\Controllers\Spd\AkpdController;
use App\Http\Controllers\Spd\KebijakanSpdController;
use App\Http\Controllers\Spd\OtorisasiSpdController;
use App\Http\Controllers\Spd\SpdController;
use Illuminate\Support\Facades\Route;

// Langkah 10 SPD (F16, F18–F20). Permission: kebijakan-spd.*, spd.* (docs/RENCANA_MENU_FITUR_ROLE.md §4.4);
// permission tiap aksi alur dicek lagi DokumenWorkflowService.
Route::prefix('spd')->name('spd.')->group(function () {
    Route::prefix('kebijakan')->name('kebijakan.')->controller(KebijakanSpdController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:kebijakan-spd.view')->name('index');
        Route::put('/', 'simpan')->middleware('permission:kebijakan-spd.edit')->name('simpan');
    });

    // 12i AKPD belanja: Kuasa BUD / BUD (akpd.*); aturan alur dicek lagi DokumenWorkflowService
    Route::prefix('akpd')->name('akpd.')->controller(AkpdController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:akpd.view')->name('index');
        Route::post('buka/{unit}', 'buka')->whereNumber('unit')->middleware('permission:akpd.buka')->name('buka');
        Route::get('{id}/rincian', 'rincian')->whereNumber('id')->middleware('permission:akpd.view')->name('rincian');
        Route::put('{id}/rincian', 'simpan')->whereNumber('id')->middleware('permission:akpd.edit')->name('simpan');
        Route::post('{id}/bagi-rata', 'bagiRata')->whereNumber('id')->middleware('permission:akpd.edit')->name('bagi-rata');
        Route::post('{id}/aksi/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'kunci|buka-ulang|validasi|batal-validasi')
            ->middleware('permission:akpd.kunci|akpd.buka|akpd.validasi')->name('aksi');
    });

    Route::prefix('otorisasi')->name('otorisasi.')->controller(OtorisasiSpdController::class)->middleware('permission:spd.otorisasi')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('data', 'data')->name('data');
    });

    Route::controller(SpdController::class)->group(function () {
        Route::get('{id}/rincian', 'rincian')->whereNumber('id')->middleware('permission:spd.view')->name('rincian');
        Route::put('{id}/rincian', 'simpanRincian')->whereNumber('id')->middleware('permission:spd.edit')->name('rincian.simpan');
        Route::post('{id}/aksi/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'ajukan|kembalikan|otorisasi|kunci|batal')
            ->middleware('permission:spd.ajukan|spd.otorisasi|spd.batal')->name('aksi');
    });
});
Route::masterData('spd', SpdController::class, 'spd', ['view' => 'spd.view', 'create' => 'spd.create', 'edit' => 'spd.edit', 'delete' => 'spd.batal']);
