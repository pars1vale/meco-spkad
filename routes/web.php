<?php

use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

// ======================== PUBLIC ======================== //
Route::get('/', [App\Http\Controllers\LandingController::class, 'index'])->name('landing.index');

// ⚠️ HAPUS Auth::routes() — sudah digantikan oleh routes/auth/auth.php

// ======================== AUTH + TAHUN ANGGARAN ======================== //
Route::group(['middleware' => ['auth', 'tahun.anggaran']], function () {

    // Dashboard
    Route::get('/home', [HomeController::class, 'index'])->name('home');

    // Sub-route files
    require __DIR__ . '/dashboard/referensi.php';
    require __DIR__ . '/dashboard/rkpd.php';
    require __DIR__ . '/dashboard/penganggaran.php';
    require __DIR__ . '/dashboard/dpa.php';
    require __DIR__ . '/dashboard/spd.php';
    require __DIR__ . '/dashboard/penatausahaan.php';
    require __DIR__ . '/dashboard/monitoring.php';
    require __DIR__ . '/dashboard/standarharga.php';
    require __DIR__ . '/dashboard/penjadwalan.php';
    require __DIR__ . '/dashboard/pengaturan.php';
});

// ======================== AUTH ROUTES ======================== //
require __DIR__ . '/auth/auth.php';

Route::get('/404', function () {
    abort(404);
})->name('404');
