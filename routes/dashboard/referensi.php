<?php

use App\Http\Controllers\Referensi\AkunController;
use App\Http\Controllers\Referensi\JabatanController;
use App\Http\Controllers\Referensi\KemiskinanLabelController;
use App\Http\Controllers\Referensi\LabelPrioritasController;
use App\Http\Controllers\Referensi\MappingKemiskinanController;
use App\Http\Controllers\Referensi\MappingSpmController;
use App\Http\Controllers\Referensi\Nomenklatur\BidangUrusanController;
use App\Http\Controllers\Referensi\Nomenklatur\KegiatanController;
use App\Http\Controllers\Referensi\Nomenklatur\ProgramController;
use App\Http\Controllers\Referensi\Nomenklatur\SubKegiatanController;
use App\Http\Controllers\Referensi\Nomenklatur\UrusanController;
use App\Http\Controllers\Referensi\PangkatGolonganController;
use App\Http\Controllers\Referensi\SatuanController;
use App\Http\Controllers\Referensi\SpmLabelController;
use App\Http\Controllers\Referensi\SumberDanaController;
use App\Http\Controllers\Referensi\WilayahController;
use Illuminate\Support\Facades\Route;

// Data master referensi. Permission: referensi.view / .create / .edit / .delete (lihat Route::masterData).
Route::prefix('referensi')->group(function () {
    Route::masterData('urusan', UrusanController::class, 'referensi.urusan', 'referensi');
    Route::masterData('bidang-urusan', BidangUrusanController::class, 'referensi.bidang-urusan', 'referensi');
    Route::masterData('program', ProgramController::class, 'referensi.program', 'referensi');
    Route::masterData('kegiatan', KegiatanController::class, 'referensi.kegiatan', 'referensi');
    Route::masterData('sub-kegiatan', SubKegiatanController::class, 'referensi.sub-kegiatan', 'referensi');
    Route::masterData('akun', AkunController::class, 'referensi.akun', 'referensi');
    Route::masterData('sumber-dana', SumberDanaController::class, 'referensi.sumber-dana', 'referensi');
    Route::masterData('satuan', SatuanController::class, 'referensi.satuan', 'referensi');
    Route::masterData('wilayah', WilayahController::class, 'referensi.wilayah', 'referensi');
    Route::masterData('label-prioritas', LabelPrioritasController::class, 'referensi.label-prioritas', 'referensi');
    Route::masterData('label-spm', SpmLabelController::class, 'referensi.spm-label', 'referensi');
    Route::masterData('mapping-spm', MappingSpmController::class, 'referensi.mapping-spm', 'referensi');
    Route::masterData('label-kemiskinan', KemiskinanLabelController::class, 'referensi.kemiskinan-label', 'referensi');
    Route::masterData('mapping-kemiskinan', MappingKemiskinanController::class, 'referensi.mapping-kemiskinan', 'referensi');
    Route::masterData('pangkat-golongan', PangkatGolonganController::class, 'referensi.pangkat-golongan', 'referensi');
    Route::masterData('jabatan', JabatanController::class, 'referensi.jabatan', 'referensi');
});
