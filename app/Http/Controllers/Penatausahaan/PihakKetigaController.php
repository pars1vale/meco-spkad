<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\PihakKetigaRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\BankService;
use App\Services\Penatausahaan\PihakKetigaService;
use Illuminate\Database\Eloquent\Model;

/** Langkah 11c (F12): pihak ketiga; NPWP asli hanya untuk yang berhak ubah. */
class PihakKetigaController extends MasterDataController
{
    protected string $route = 'penatausahaan.pihak-ketiga';

    protected string|array $izin = 'pihak-ketiga';

    protected function service(): MasterDataService
    {
        return app(PihakKetigaService::class);
    }

    protected function request(): string
    {
        return PihakKetigaRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Pihak Ketiga',
            'breadcrumb' => ['Data Penatausahaan', 'Pihak Ketiga'],
            'ukuran_modal' => 'mw-750px',
            'kolom' => [
                ['data' => 'nama', 'judul' => 'Nama', 'urut' => 'pihak_ketiga.nama', 'lebar' => '220px'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'pihak_ketiga.jenis'],
                ['data' => 'npwp_samar', 'judul' => 'NPWP'],
                ['data' => 'rekening_teks', 'judul' => 'Rekening'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif', 'urut' => 'pihak_ketiga.active'],
            ],
            'form' => [
                ['nama' => 'nama', 'label' => 'Nama', 'tipe' => 'text', 'wajib' => true, 'lebar' => 8, 'bantuan' => 'Nama badan usaha / orang sesuai dokumen.'],
                ['nama' => 'jenis', 'label' => 'Jenis', 'tipe' => 'select', 'opsi' => PihakKetigaService::JENIS, 'wajib' => true, 'bawaan' => 'rekanan', 'lebar' => 4],
                ['nama' => 'npwp', 'label' => 'NPWP', 'tipe' => 'text', 'maks' => 30, 'lebar' => 6, 'bantuan' => '15/16 digit; disimpan terenkripsi.'],
                ['nama' => 'alamat', 'label' => 'Alamat', 'tipe' => 'textarea'],
                ['nama' => 'id_bank', 'label' => 'Bank', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.kas-daerah.bank.pilihan', 'lebar' => 4],
                ['nama' => 'no_rekening', 'label' => 'Nomor rekening', 'tipe' => 'text', 'maks' => 50, 'lebar' => 4],
                ['nama' => 'nama_rekening', 'label' => 'Nama pemilik rekening', 'tipe' => 'text', 'lebar' => 4,
                    'bantuan' => 'Rekening diisi lengkap atau dikosongkan semua.'],
                ['nama' => 'active', 'label' => 'Aktif (dapat dipilih di kontrak & SPP)', 'tipe' => 'switch', 'bawaan' => true],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => PihakKetigaService::JENIS],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => PihakKetigaService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'jenis_teks' => PihakKetigaService::JENIS[$model->jenis] ?? $model->jenis,
            'npwp_samar' => PihakKetigaService::samarkan($model->npwp),
            'rekening_teks' => $model->no_rekening ? $model->bank?->nama_bank.' '.$model->no_rekening.' a.n. '.$model->nama_rekening : '-',
        ]);
    }

    /** NPWP asli hanya untuk yang boleh mengubah; selainnya disamarkan. */
    protected function nilaiForm(Model $model): array
    {
        $boleh = auth()->user()->can('pihak-ketiga.edit');

        return array_merge(parent::nilaiForm($model), ['npwp' => $boleh ? $model->npwp : PihakKetigaService::samarkan($model->npwp)]);
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_bank' => $model->bank ? app(BankService::class)->label($model->bank) : null];
    }
}
