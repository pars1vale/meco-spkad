<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\BankRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\BankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 11a: master bank (permission kas-daerah.view / .edit). */
class BankController extends MasterDataController
{
    protected string $route = 'penatausahaan.kas-daerah.bank';

    protected string|array $izin = KasDaerah::IZIN;

    protected function service(): MasterDataService
    {
        return app(BankService::class);
    }

    protected function request(): string
    {
        return BankRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Bank',
            'breadcrumb' => ['Data Penatausahaan', 'Bank & RKUD', 'Bank'],
            'kolom' => [
                ['data' => 'kode_bank', 'judul' => 'Kode', 'urut' => 'kode_bank', 'format' => 'kode', 'lebar' => '120px'],
                ['data' => 'nama_bank', 'judul' => 'Nama Bank', 'urut' => 'nama_bank'],
            ],
            'form' => [
                ['nama' => 'kode_bank', 'label' => 'Kode bank', 'tipe' => 'text', 'wajib' => true, 'maks' => 20, 'lebar' => 4,
                    'bantuan' => 'Mis. kode kliring/sandi bank.'],
                ['nama' => 'nama_bank', 'label' => 'Nama bank', 'tipe' => 'text', 'wajib' => true, 'lebar' => 8],
            ],
        ];
    }

    /** Pilihan bank untuk form modul lain (rekening SKPD, pihak ketiga); izin cukup salah satu menu pemakainya. */
    public function pilihan(Request $request): JsonResponse
    {
        return $this->opsi($request);
    }
}
