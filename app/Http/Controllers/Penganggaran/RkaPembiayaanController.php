<?php

namespace App\Http\Controllers\Penganggaran;

use App\Services\Penganggaran\RkaNonBelanjaService;
use App\Services\Penganggaran\RkaPembiayaanService;
use Illuminate\Database\Eloquent\Model;

/** Penerimaan (6.1) dan pengeluaran (6.2) pembiayaan dalam satu daftar, dibedakan dari kode akun. */
class RkaPembiayaanController extends RkaNonBelanjaController
{
    protected string $route = 'penganggaran.rka-pembiayaan';

    protected string|array $izin = 'rka-pembiayaan';

    protected function modul(): string
    {
        return 'rka-pembiayaan';
    }

    protected function judul(): string
    {
        return 'RKA Pembiayaan';
    }

    protected function rka(): RkaNonBelanjaService
    {
        return app(RkaPembiayaanService::class);
    }

    protected function kolomTambahan(): array
    {
        return [['data' => 'arah', 'judul' => 'Jenis']];
    }

    protected function filterTambahan(): array
    {
        return [['nama' => 'arah', 'label' => 'Penerimaan & pengeluaran', 'tipe' => 'select', 'opsi' => ['penerimaan' => 'Penerimaan (6.1)', 'pengeluaran' => 'Pengeluaran (6.2)']]];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), ['arah' => RkaPembiayaanService::arah($model->akun->kode_akun)]);
    }
}
