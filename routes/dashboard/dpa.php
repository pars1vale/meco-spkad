<?php

use App\Http\Controllers\Dpa\DpaController;
use Illuminate\Support\Facades\Route;

// Langkah 9 DPA. Permission: dpa.* (docs/RENCANA_MENU_FITUR_ROLE.md §4.3); permission tiap aksi alur dicek lagi DokumenWorkflowService.
Route::prefix('dpa')->name('dpa.')->controller(DpaController::class)->group(function () {
    Route::middleware('permission:dpa.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('data', 'data')->name('data');
        Route::get('{id}', 'detail')->whereNumber('id')->name('detail');
    });
    Route::post('bentuk/{jadwal}', 'generate')->whereNumber('jadwal')->middleware('permission:dpa.generate')->name('generate');
    Route::post('massal/{aksi}', 'massal')->where('aksi', 'ajukan|verifikasi|sahkan|kunci')
        ->middleware('permission:dpa.ajukan|dpa.verifikasi|dpa.sahkan|dpa.kunci')->name('massal');
    Route::post('{id}/{aksi}', 'aksi')->whereNumber('id')->where('aksi', 'ajukan|verifikasi|kembalikan|sahkan|kunci')
        ->middleware('permission:dpa.ajukan|dpa.verifikasi|dpa.sahkan|dpa.kunci')->name('aksi');
});
