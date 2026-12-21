<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\PihakKetigaRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\BankService;
use App\Services\Penatausahaan\PihakKetigaService;
use Illuminate\Database\Eloquent\Model;

/** Langkah 11c (F12): pihak ketiga; NPWP & NIK asli hanya untuk yang berhak ubah. */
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
                ['data' => 'nama_teks', 'judul' => 'Nama', 'urut' => 'pihak_ketiga.nama', 'lebar' => '220px'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'pihak_ketiga.jenis'],
                ['data' => 'bentuk_teks', 'judul' => 'Bentuk / Kategori', 'urut' => 'pihak_ketiga.bentuk'],
                ['data' => 'telepon', 'judul' => 'Telepon'],
                ['data' => 'npwp_samar', 'judul' => 'NPWP'],
                ['data' => 'rekening_teks', 'judul' => 'Rekening'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif', 'urut' => 'pihak_ketiga.active'],
            ],
            'form' => [
                ['nama' => 'bentuk', 'label' => 'Bentuk', 'tipe' => 'select', 'opsi' => PihakKetigaService::BENTUK, 'wajib' => true, 'bawaan' => 'perorangan', 'lebar' => 4],
                ['nama' => 'jenis', 'label' => 'Jenis', 'tipe' => 'select', 'opsi' => PihakKetigaService::JENIS, 'wajib' => true, 'bawaan' => 'rekanan', 'lebar' => 4],
                ['nama' => 'kategori', 'label' => 'Kategori', 'tipe' => 'select', 'opsi' => PihakKetigaService::KATEGORI, 'wajib' => true, 'bawaan' => 'non_pns', 'lebar' => 4,
                    'tampil_bila' => ['bentuk' => ['perorangan']]],
                ['nama' => 'nama', 'label' => 'Nama', 'tipe' => 'text', 'wajib' => true, 'lebar' => 12, 'bantuan' => 'Nama orang sesuai dokumen.',
                    'tampil_bila' => ['bentuk' => ['perorangan']]],
                ['nama' => 'nama_badan', 'label' => 'Nama perusahaan / jasa / usaha / lainnya', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6,
                    'tampil_bila' => ['bentuk' => ['badan_usaha']], 'bantuan' => 'Nama badan usaha sesuai dokumen; badan usaha selalu Non-PNS.'],
                ['nama' => 'nama_pic', 'label' => 'Nama PIC', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6,
                    'tampil_bila' => ['bentuk' => ['badan_usaha']], 'bantuan' => 'Penanggung jawab / kontak badan usaha.'],
                ['nama' => 'telepon', 'label' => 'Nomor telepon', 'tipe' => 'text', 'maks' => 30, 'lebar' => 6, 'bantuan' => 'Wajib untuk badan usaha.'],
                ['nama' => 'nik', 'label' => 'NIK', 'tipe' => 'text', 'maks' => 30, 'lebar' => 6,
                    'bantuan' => 'Opsional; NIK orang perorangan atau PIC badan usaha. Disimpan terenkripsi.'],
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
                ['nama' => 'bentuk', 'label' => 'Semua bentuk', 'tipe' => 'select', 'opsi' => PihakKetigaService::BENTUK],
                ['nama' => 'kategori', 'label' => 'Semua kategori', 'tipe' => 'select', 'opsi' => PihakKetigaService::KATEGORI],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => PihakKetigaService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'jenis_teks' => PihakKetigaService::JENIS[$model->jenis] ?? $model->jenis,
            'nama_teks' => $model->nama.($model->nama_pic ? ' · PIC: '.$model->nama_pic : ''),
            'bentuk_teks' => (PihakKetigaService::BENTUK[$model->bentuk] ?? $model->bentuk).' · '.(PihakKetigaService::KATEGORI[$model->kategori] ?? $model->kategori),
            'telepon' => $model->telepon ?? '-',
            'npwp_samar' => PihakKetigaService::samarkan($model->npwp),
            'rekening_teks' => $model->no_rekening ? $model->bank?->nama_bank.' '.$model->no_rekening.' a.n. '.$model->nama_rekening : '-',
        ]);
    }

    /** NPWP & NIK asli hanya untuk yang boleh mengubah; selainnya disamarkan. */
    protected function nilaiForm(Model $model): array
    {
        $boleh = auth()->user()->can('pihak-ketiga.edit');

        return array_merge(parent::nilaiForm($model), [
            'npwp' => $boleh ? $model->npwp : PihakKetigaService::samarkan($model->npwp),
            'nik' => $boleh ? $model->nik : PihakKetigaService::samarkan($model->nik),
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_bank' => $model->bank ? app(BankService::class)->label($model->bank) : null];
    }
}
