<?php

use App\Http\Controllers\Penganggaran\RenjaController;
use Illuminate\Support\Facades\Route;

// Permission: renja.*, rka-belanja.*, rak.*, ... (docs/RENCANA_MENU_FITUR_ROLE.md §4.2)
Route::prefix('penganggaran')->name('penganggaran.')->group(function () {
    // 8a Renja / Sub Kegiatan
    Route::prefix('renja')->name('renja.')->controller(RenjaController::class)->group(function () {
        Route::post('salin', 'salin')->middleware('permission:renja.create')->name('salin');
        Route::get('{id}/detail', 'detail')->whereNumber('id')->middleware('permission:renja.view')->name('detail');
        Route::put('{id}/sumber-dana', 'sumberDana')->whereNumber('id')->middleware('permission:renja.edit|rka-belanja.edit')->name('sumber-dana');
        Route::put('{id}/indikator', 'indikator')->whereNumber('id')->middleware('permission:renja.edit')->name('indikator');
        Route::put('{id}/pagu', 'pagu')->whereNumber('id')->middleware('permission:renja.set-pagu')->name('pagu');
        // permission ajukan dicek DokumenWorkflowService (renja.ajukan | rka-belanja.ajukan)
        Route::post('{id}/ajukan', 'ajukan')->whereNumber('id')->middleware('permission:renja.ajukan|rka-belanja.ajukan')->name('ajukan');
    });
    Route::masterData('renja', RenjaController::class, 'renja', 'renja');
});
