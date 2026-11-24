<?php

use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaPembiayaanController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaRekapBelanjaController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaPendapatanController;
use App\Http\Controllers\Rkpd\DokumenAnggaran\RkaSkpdController;
use App\Http\Controllers\Rkpd\JadwalController;
use App\Http\Controllers\Rkpd\RenjaController;
use App\Http\Controllers\Rkpd\RincianBelanjaController;
use App\Http\Controllers\Rkpd\TahapPenjadwalanController;
use App\Http\Controllers\Rkpd\TahunAnggaranController;
use App\Http\Controllers\Rkpd\PeriodeRpjmdController;
use App\Http\Controllers\Rkpd\TahapController;
use App\Http\Controllers\Rkpd\SubTahapController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('rkpd')->group(function () {
    // ==================== TAHUN ANGGARAN ====================
    Route::get('/tahun-anggaran', [TahunAnggaranController::class, 'index'])->name('rkpd.tahun-anggaran.index');
    Route::post('/tahun-anggaran', [TahunAnggaranController::class, 'store'])->name('rkpd.tahun-anggaran.store');
    Route::get('/tahun-anggaran/{id}/edit', [TahunAnggaranController::class, 'edit'])->name('rkpd.tahun-anggaran.edit');
    Route::put('/tahun-anggaran/{id}', [TahunAnggaranController::class, 'update'])->name('rkpd.tahun-anggaran.update');
    Route::patch('/tahun-anggaran/{id}/set-active', [TahunAnggaranController::class, 'setActive'])->name('rkpd.tahun-anggaran.set-active');
    Route::delete('/tahun-anggaran/{id}', [TahunAnggaranController::class, 'destroy'])->name('rkpd.tahun-anggaran.destroy');
    Route::post('/tahun-anggaran/bulk-delete', [TahunAnggaranController::class, 'bulkDelete'])->name('rkpd.tahun-anggaran.bulk-delete');

    // ==================== PERIODE RPJMD ====================
    Route::get('/periode-rpjmd', [PeriodeRpjmdController::class, 'index'])->name('rkpd.periode-rpjmd.index');
    Route::post('/periode-rpjmd', [PeriodeRpjmdController::class, 'store'])->name('rkpd.periode-rpjmd.store');
    Route::get('/periode-rpjmd/{id}/edit', [PeriodeRpjmdController::class, 'edit'])->name('rkpd.periode-rpjmd.edit');
    Route::put('/periode-rpjmd/{id}', [PeriodeRpjmdController::class, 'update'])->name('rkpd.periode-rpjmd.update');
    Route::delete('/periode-rpjmd/{id}', [PeriodeRpjmdController::class, 'destroy'])->name('rkpd.periode-rpjmd.destroy');
    Route::post('/periode-rpjmd/bulk-delete', [PeriodeRpjmdController::class, 'bulkDelete'])->name('rkpd.periode-rpjmd.bulk-delete');

    // ==================== TAHAP ====================
    Route::get('/tahap', [TahapController::class, 'index'])->name('rkpd.tahap.index');
    Route::post('/tahap', [TahapController::class, 'store'])->name('rkpd.tahap.store');
    Route::get('/tahap/{id}/edit', [TahapController::class, 'edit'])->name('rkpd.tahap.edit');
    Route::put('/tahap/{id}', [TahapController::class, 'update'])->name('rkpd.tahap.update');
    Route::delete('/tahap/{id}', [TahapController::class, 'destroy'])->name('rkpd.tahap.destroy');
    Route::post('/tahap/bulk-delete', [TahapController::class, 'bulkDelete'])->name('rkpd.tahap.bulk-delete');

    // ==================== SUB TAHAP ====================
    Route::get('/sub-tahap', [SubTahapController::class, 'index'])->name('rkpd.sub-tahap.index');
    Route::post('/sub-tahap', [SubTahapController::class, 'store'])->name('rkpd.sub-tahap.store');
    Route::get('/sub-tahap/{id}/edit', [SubTahapController::class, 'edit'])->name('rkpd.sub-tahap.edit');
    Route::put('/sub-tahap/{id}', [SubTahapController::class, 'update'])->name('rkpd.sub-tahap.update');
    Route::delete('/sub-tahap/{id}', [SubTahapController::class, 'destroy'])->name('rkpd.sub-tahap.destroy');
    Route::post('/sub-tahap/bulk-delete', [SubTahapController::class, 'bulkDelete'])->name('rkpd.sub-tahap.bulk-delete');

    // ==================== JADWAL ====================
    Route::get('/jadwal', [JadwalController::class, 'index'])->name('rkpd.jadwal.index');
    Route::post('/jadwal', [JadwalController::class, 'store'])->name('rkpd.jadwal.store');
    Route::get('/jadwal/{id}/edit', [JadwalController::class, 'edit'])->name('rkpd.jadwal.edit');
    Route::put('/jadwal/{id}', [JadwalController::class, 'update'])->name('rkpd.jadwal.update');
    Route::patch('/jadwal/{id}/toggle-lock', [JadwalController::class, 'toggleLock'])->name('rkpd.jadwal.toggle-lock');
    Route::delete('/jadwal/{id}', [JadwalController::class, 'destroy'])->name('rkpd.jadwal.destroy');
    Route::post('/jadwal/bulk-delete', [JadwalController::class, 'bulkDelete'])->name('rkpd.jadwal.bulk-delete');

    // ==================== RENJA (Sub Kegiatan) ====================
    Route::get('/renja', [RenjaController::class, 'index'])->name('rkpd.renja.index');
    Route::get('/renja/sub-kegiatan', [RenjaController::class, 'getSubKegiatanBySkpd'])->name('sub-kegiatan');
    Route::post('/rkpd/renja/store', [RenjaController::class, 'store'])->name('renja.store');
    Route::get('renja/data', [RenjaController::class, 'getData'])->name('renja.data');
    Route::get('renja/ringkasan-pagu', [RenjaController::class, 'ringkasanPagu'])->name('renja.ringkasan-pagu');
    Route::get('/renja/{id}/edit', [RenjaController::class, 'edit'])->name('renja.edit');
    Route::put('/renja/{id}', [RenjaController::class, 'update'])->name('renja.update');
    Route::delete('/renja/{id}', [RenjaController::class, 'destroy'])->name('renja.destroy');
    Route::get('/renja/export-pdf/{id_skpd}', [RenjaController::class, 'exportPdf'])->name('renja.export-pdf');
    Route::get('/renja/{id}/cetak-rincian', [RenjaController::class, 'cetakRincian'])->name('renja.cetak-rincian');
    Route::get('rkpd/renja/{id}/ttd-default', [RenjaController::class, 'ttdDefault'])->name('renja.ttd-default');
    // View Rincian Belanja
    Route::get('/renja/{id}/rincian', [RincianBelanjaController::class, 'index'])->name('renja.rincian');
    // CRUD Rincian
    Route::post('/rincian/store', [RincianBelanjaController::class, 'storerincian'])->name('rincian.store');
    Route::put('/rincian/update/{id}', [RincianBelanjaController::class, 'updateRincian'])->name('rincian.update');
    Route::delete('/rincian/delete/{id}', [RincianBelanjaController::class, 'destroyRincian'])->name('rincian.delete');
    Route::get('/rincian/edit/{id}', [RincianBelanjaController::class, 'editRincian'])->name('rincian.edit');

    // Akun & Detail Akun
    Route::get('/rincian/get-akun', [RincianBelanjaController::class, 'getAkunByJenisBelanja'])->name('rincian.get-akun');
    Route::get('/rincian/get-detail-akun', [RincianBelanjaController::class, 'getDetailAkun'])->name('rincian.get-detail-akun');

    // SSH & Search Komponen
    Route::get('/rincian/get-ssh-data', [RincianBelanjaController::class, 'getSshData'])->name('rincian.get-ssh-data');
    Route::get('/rincian/search-komponen', [RincianBelanjaController::class, 'searchKomponen'])->name('rincian.search-komponen');

    // Paket Belanja
    Route::get('/paket-belanja/list', [RincianBelanjaController::class, 'getPaketBelanjaList'])->name('paket.list');
    Route::post('/paket-belanja/store', [RincianBelanjaController::class, 'storePaketBelanja'])->name('paket.store');
    Route::get('/paket-belanja/detail/{id}', [RincianBelanjaController::class, 'getPaketBelanjaDetail'])->name('paket.detail');
    Route::put('/paket-belanja/update/{id}', [RincianBelanjaController::class, 'updatePaketBelanja'])->name('paket.update');
    Route::delete('/paket-belanja/delete/{id}', [RincianBelanjaController::class, 'deletePaketBelanja'])->name('paket.delete');

    // Mintag (Kategori Belanja)
    Route::get('mintag/list', [RincianBelanjaController::class, 'getMintagList'])->name('mintag.list');
    Route::post('mintag/store', [RincianBelanjaController::class, 'storeMintag'])->name('mintag.store');

    // dokumen anggaran
    Route::middleware('auth')->prefix('dokumen-anggaran')->group(function () {
        Route::get('/rka-skpd', [RkaSkpdController::class, 'index'])->name('rka-skpd.index');
        Route::get('/rka-skpd/{idSkpd}/ttd-default', [RkaSkpdController::class, 'ttdDefault'])->name('rka-skpd.ttd-default');
        Route::get('/rka-skpd/{idSkpd}/cetak', [RkaSkpdController::class, 'cetak'])->name('rka-skpd.cetak');

        Route::get('/rka-pendapatan', [RkaPendapatanController::class, 'index'])->name('rka-pendapatan.index');
        Route::get('/rka-pendapatan/{idSkpd}/ttd-default', [RkaPendapatanController::class, 'ttdDefault'])->name('rka-pendapatan.ttd-default');
        Route::get('/rka-pendapatan/{idSkpd}/cetak', [RkaPendapatanController::class, 'cetak'])->name('rka-pendapatan.cetak');
        Route::get('/rka-pendapatan/{idSkpd}/unduh', [RkaPendapatanController::class, 'unduhPdf'])->name('rka-pendapatan.unduh');

        Route::get('/rka-pembiayaan', [RkaPembiayaanController::class, 'index'])->name('rka-pembiayaan.index');
        Route::get('/rka-pembiayaan/{idSkpd}/ttd-default', [RkaPembiayaanController::class, 'ttdDefault'])->name('rka-pembiayaan.ttd-default');
        Route::get('/rka-pembiayaan/{idSkpd}/cetak', [RkaPembiayaanController::class, 'cetak'])->name('rka-pembiayaan.cetak');
        Route::get('/rka-pembiayaan/{idSkpd}/unduh', [RkaPembiayaanController::class, 'unduhPdf'])->name('rka-pembiayaan.unduh');

        Route::get('/rka-rekap-belanja', [RkaRekapBelanjaController::class, 'index'])->name('rka-rekap-belanja.index');
        Route::get('/rka-rekap-belanja/{idSkpd}/ttd-default', [RkaRekapBelanjaController::class, 'ttdDefault'])->name('rka-rekap-belanja.ttd-default');
        Route::get('/rka-rekap-belanja/{idSkpd}/cetak', [RkaRekapBelanjaController::class, 'cetak'])->name('rka-rekap-belanja.cetak');
        Route::get('/rka-rekap-belanja/{idSkpd}/unduh', [RkaRekapBelanjaController::class, 'unduhPdf'])->name('rka-rekap-belanja.unduh');
    });
});
