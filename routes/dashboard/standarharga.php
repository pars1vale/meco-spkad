<?php

use App\Http\Controllers\StandarHarga\KelompokStandarHargaController;
use App\Http\Controllers\StandarHarga\StandarHargaController;
use Illuminate\Support\Facades\Route;

// Permission: standar-harga.view / .create / .edit / .delete (lihat Route::masterData).
Route::prefix('standar-harga')->group(function () {
    Route::masterData('kelompok', KelompokStandarHargaController::class, 'standar-harga.kelompok', 'standar-harga');
    Route::masterData('item', StandarHargaController::class, 'standar-harga.item', 'standar-harga');
});
