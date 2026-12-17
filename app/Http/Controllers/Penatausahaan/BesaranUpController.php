<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\BesaranUpRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\BesaranUpService;
use Illuminate\Database\Eloquent\Model;

/** Langkah 11b: besaran UP & UP-KKPD per unit per TA. */
class BesaranUpController extends MasterDataController
{
    protected string $route = 'penatausahaan.besaran-up';

    protected string|array $izin = ['view' => 'besaran-up.view', 'create' => 'besaran-up.edit', 'edit' => 'besaran-up.edit', 'delete' => 'besaran-up.edit'];

    protected function service(): MasterDataService
    {
        return app(BesaranUpService::class);
    }

    protected function request(): string
    {
        return BesaranUpRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Besaran UP',
            'breadcrumb' => ['Data Penatausahaan', 'Besaran UP'],
            'kolom' => [
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '320px'],
                ['data' => 'besaran_up', 'judul' => 'Besaran UP', 'urut' => 'besaran_up.besaran_up', 'format' => 'uang'],
                ['data' => 'besaran_up_kkpd', 'judul' => 'Bagian UP-KKPD', 'urut' => 'besaran_up.besaran_up_kkpd', 'format' => 'uang'],
                ['data' => 'up_tunai', 'judul' => 'UP Tunai/Bank', 'format' => 'uang'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'kunci_saat_ubah' => true],
                ['nama' => 'besaran_up', 'label' => 'Besaran UP', 'tipe' => 'uang', 'wajib' => true, 'lebar' => 6, 'bantuan' => 'Batas SPP UP unit pada TA ini.'],
                ['nama' => 'besaran_up_kkpd', 'label' => 'Bagian UP-KKPD', 'tipe' => 'uang', 'lebar' => 6, 'bawaan' => 0,
                    'bantuan' => 'Bagian UP yang digunakan lewat Kartu Kredit Pemerintah Daerah; tidak melebihi besaran UP.'],
            ],
            'filter' => [
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'up_tunai' => bcsub((string) $model->besaran_up, (string) $model->besaran_up_kkpd, 2),
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_unit' => app(UnitService::class)->label($model->unit)];
    }
}
