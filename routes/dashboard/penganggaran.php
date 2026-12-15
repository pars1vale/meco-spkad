<?php

use App\Http\Controllers\Penganggaran\PenetapanController;
use App\Http\Controllers\Penganggaran\RakController;
use App\Http\Controllers\Penganggaran\RenjaController;
use App\Http\Controllers\Penganggaran\RkaBelanjaController;
use App\Http\Controllers\Penganggaran\RkaPembiayaanController;
use App\Http\Controllers\Penganggaran\RkaPendapatanController;
use App\Http\Controllers\Penganggaran\VerifikasiTapdController;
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

    // 8b RKA Belanja: daftar baca saja (baris Renja) + rincian per sub kegiatan
    Route::prefix('rka-belanja')->name('rka-belanja.')->controller(RkaBelanjaController::class)->group(function () {
        Route::middleware('permission:rka-belanja.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('data', 'data')->name('data');
            Route::get('{id}', 'rincian')->whereNumber('id')->name('rincian');
            Route::get('{id}/komponen', 'komponen')->whereNumber('id')->name('komponen');
        });
        Route::post('{id}/kelompok', 'simpanKelompok')->whereNumber('id')->middleware('permission:rka-belanja.create')->name('kelompok.store');
        Route::put('{id}/kelompok/{idKelompok}', 'simpanKelompok')->whereNumber(['id', 'idKelompok'])->middleware('permission:rka-belanja.edit')->name('kelompok.update');
        Route::delete('{id}/kelompok/{idKelompok}', 'hapusKelompok')->whereNumber(['id', 'idKelompok'])->middleware('permission:rka-belanja.delete')->name('kelompok.destroy');
        Route::post('{id}/rincian', 'simpanRincian')->whereNumber('id')->middleware('permission:rka-belanja.create')->name('rincian.store');
        Route::put('{id}/rincian/{idRincian}', 'simpanRincian')->whereNumber(['id', 'idRincian'])->middleware('permission:rka-belanja.edit')->name('rincian.update');
        Route::delete('{id}/rincian/{idRincian}', 'hapusRincian')->whereNumber(['id', 'idRincian'])->middleware('permission:rka-belanja.delete')->name('rincian.destroy');
    });

    // 8c Anggaran Kas (RAK)
    Route::prefix('rak')->name('rak.')->controller(RakController::class)->group(function () {
        Route::middleware('permission:rak.view')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('data', 'data')->name('data');
            Route::get('{id}', 'isi')->whereNumber('id')->name('isi');
        });
        Route::put('{id}', 'simpan')->whereNumber('id')->middleware('permission:rak.edit')->name('simpan');
        Route::post('{id}/bagi-rata', 'bagiRata')->whereNumber('id')->middleware('permission:rak.edit')->name('bagi-rata');
    });

    // 8d RKA Pendapatan & Pembiayaan (data master + ajukan)
    foreach (['rka-pendapatan' => RkaPendapatanController::class, 'rka-pembiayaan' => RkaPembiayaanController::class] as $modul => $controller) {
        Route::prefix($modul)->name("$modul.")->controller($controller)->group(function () use ($modul) {
            Route::get('opsi-akun', 'opsiAkun')->middleware("permission:$modul.view")->name('opsi-akun');
            Route::post('ajukan-semua', 'ajukanSemua')->middleware("permission:$modul.ajukan")->name('ajukan-semua');
            Route::post('{id}/ajukan', 'ajukan')->whereNumber('id')->middleware("permission:$modul.ajukan")->name('ajukan');
        });
        Route::masterData($modul, $controller, $modul, $modul);
    }

    // 8e Verifikasi TAPD: kotak masuk gabungan; permission per jenis dicek lagi oleh service & DokumenWorkflowService
    Route::prefix('verifikasi')->name('verifikasi.')->controller(VerifikasiTapdController::class)
        ->middleware('permission:renja.verifikasi|rka-belanja.verifikasi|rka-pendapatan.verifikasi|rka-pembiayaan.verifikasi')
        ->group(function () {
            $jenis = 'sub_keg_bl|rka_pendapatan|rka_pembiayaan';
            Route::get('/', 'index')->name('index');
            Route::get('data', 'data')->name('data');
            Route::get('{jenis}/{id}', 'detail')->where(['jenis' => $jenis])->whereNumber('id')->name('detail');
            Route::post('{jenis}/{id}/{aksi}', 'aksi')->where(['jenis' => $jenis, 'aksi' => 'verifikasi|validasi|tolak'])->whereNumber('id')->name('aksi');
        });

    // 8f Penetapan Anggaran
    Route::prefix('penetapan')->name('penetapan.')->controller(PenetapanController::class)->middleware('permission:penetapan.tetapkan')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{id}/tetapkan', 'tetapkan')->whereNumber('id')->name('tetapkan');
        Route::post('{id}/kunci', 'kunci')->whereNumber('id')->name('kunci');
    });
});
