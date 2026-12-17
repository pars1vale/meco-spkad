<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\RkudRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\BankService;
use App\Services\Penatausahaan\JenisRkudService;
use App\Services\Penatausahaan\RkudService;
use Illuminate\Database\Eloquent\Model;

/** Langkah 11a: rekening kas umum daerah (sumber kas SP2D). */
class RkudController extends MasterDataController
{
    protected string $route = 'penatausahaan.kas-daerah.rkud';

    protected string|array $izin = KasDaerah::IZIN;

    protected function service(): MasterDataService
    {
        return app(RkudService::class);
    }

    protected function request(): string
    {
        return RkudRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Rekening Kas Umum Daerah',
            'breadcrumb' => ['Data Penatausahaan', 'Bank & RKUD', 'RKUD'],
            'kolom' => [
                ['data' => 'nama_rekening', 'judul' => 'Nama Rekening', 'urut' => 'rkud.nama_rekening'],
                ['data' => 'nomor_rekening', 'judul' => 'Nomor Rekening', 'urut' => 'rkud.nomor_rekening', 'format' => 'kode'],
                ['data' => 'bank_teks', 'judul' => 'Bank', 'urut' => 'bank.nama_bank'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis'],
            ],
            'form' => [
                ['nama' => 'id_jenis_rkud', 'label' => 'Jenis RKUD', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.kas-daerah.jenis-rkud.opsi', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'id_bank', 'label' => 'Bank', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.kas-daerah.bank.pilihan', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'nama_rekening', 'label' => 'Nama rekening', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6, 'bantuan' => 'Mis. Kas Umum Daerah Kabupaten …'],
                ['nama' => 'nomor_rekening', 'label' => 'Nomor rekening', 'tipe' => 'text', 'wajib' => true, 'maks' => 50, 'lebar' => 6],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.kas-daerah.jenis-rkud.opsi'],
                ['nama' => 'bank', 'label' => 'Semua bank', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.kas-daerah.bank.pilihan'],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'bank_teks' => $model->bank->nama_bank,
            'jenis_teks' => $model->jenisRkud->nama_jenis_rkud,
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_jenis_rkud' => app(JenisRkudService::class)->label($model->jenisRkud),
            'id_bank' => app(BankService::class)->label($model->bank),
        ];
    }
}
