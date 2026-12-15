<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penjadwalan\PeriodeRpjmdRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Penjadwalan\PeriodeRpjmdService;

class PeriodeRpjmdController extends MasterDataController
{
    protected string $route = 'penjadwalan.periode-rpjmd';

    protected string|array $izin = 'jadwal';

    protected function service(): MasterDataService
    {
        return app(PeriodeRpjmdService::class);
    }

    protected function request(): string
    {
        return PeriodeRpjmdRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Periode RPJMD',
            'breadcrumb' => ['Penjadwalan', 'Periode RPJMD'],
            'kolom' => [
                ['data' => 'tahun_awal', 'judul' => 'Tahun Awal', 'urut' => 'tahun_awal'],
                ['data' => 'tahun_akhir', 'judul' => 'Tahun Akhir', 'urut' => 'tahun_akhir'],
            ],
            'form' => [
                ['nama' => 'tahun_awal', 'label' => 'Tahun awal', 'tipe' => 'tahun', 'wajib' => true, 'bantuan' => 'Tahun akhir = tahun awal + 4.'],
            ],
        ];
    }
}
