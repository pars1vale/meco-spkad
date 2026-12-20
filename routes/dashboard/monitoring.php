<?php

use App\Http\Controllers\Monitoring\SisaPaguController;
use Illuminate\Support\Facades\Route;

// Langkah 13 Monitoring & Laporan (docs/RENCANA_MENU_FITUR_ROLE.md §4.7).
Route::prefix('monitoring')->group(function () {
    // 13c Monitoring Sisa Pagu (F15)
    Route::get('sisa-pagu', SisaPaguController::class)->middleware('permission:monitoring-pagu.view')->name('monitoring.sisa-pagu');
});
