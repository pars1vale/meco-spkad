<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\RekeningSkpdRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\BankService;
use App\Services\Penatausahaan\RekeningSkpdService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/** Langkah 11b: rekening bendahara per unit per TA. */
class RekeningSkpdController extends MasterDataController
{
    protected string $route = 'penatausahaan.rekening-skpd';

    protected string|array $izin = ['view' => 'rekening-skpd.view', 'create' => 'rekening-skpd.edit', 'edit' => 'rekening-skpd.edit', 'delete' => 'rekening-skpd.edit'];

    protected function service(): MasterDataService
    {
        return app(RekeningSkpdService::class);
    }

    protected function request(): string
    {
        return RekeningSkpdRequest::class;
    }

    protected function tampilan(): array
    {
        $tahun = (int) session('tahun_anggaran', now()->year);

        return [
            'judul' => 'Rekening SKPD',
            'breadcrumb' => ['Data Penatausahaan', 'Rekening SKPD'],
            'tombol' => auth()->user()->can('rekening-skpd.edit') ? [[
                'label' => 'Salin dari TA '.($tahun - 1), 'ikon' => 'ki-copy', 'url' => route('penatausahaan.rekening-skpd.salin'),
                'konfirmasi' => 'Salin rekening aktif TA '.($tahun - 1).' ke unit berkode sama yang belum memiliki rekening pada TA '.$tahun.'?',
            ]] : [],
            'kolom' => [
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '280px'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'rekening_skpd.jenis'],
                ['data' => 'bank.nama_bank', 'judul' => 'Bank'],
                ['data' => 'no_rekening', 'judul' => 'Nomor Rekening', 'urut' => 'rekening_skpd.no_rekening', 'format' => 'kode'],
                ['data' => 'nama_rekening', 'judul' => 'Atas Nama', 'urut' => 'rekening_skpd.nama_rekening'],
                ['data' => 'is_active', 'judul' => 'Status', 'format' => 'aktif', 'urut' => 'rekening_skpd.is_active'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'kunci_saat_ubah' => true],
                ['nama' => 'jenis', 'label' => 'Jenis rekening', 'tipe' => 'select', 'opsi' => RekeningSkpdService::JENIS, 'wajib' => true, 'bawaan' => 'pengeluaran', 'kunci_saat_ubah' => true],
                ['nama' => 'id_bank', 'label' => 'Bank', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.kas-daerah.bank.pilihan', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'no_rekening', 'label' => 'Nomor rekening', 'tipe' => 'text', 'wajib' => true, 'maks' => 50, 'lebar' => 6],
                ['nama' => 'nama_rekening', 'label' => 'Atas nama', 'tipe' => 'text', 'wajib' => true, 'bantuan' => 'Mis. Bendahara Pengeluaran Dinas …'],
                ['nama' => 'is_active', 'label' => 'Aktif (satu rekening aktif per unit per jenis; pengeluaran dipakai SPP UP/GU/TU)', 'tipe' => 'switch', 'bawaan' => true],
            ],
            'filter' => [
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => RekeningSkpdService::JENIS],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => RekeningSkpdService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), ['unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'jenis_teks' => RekeningSkpdService::JENIS[$model->jenis] ?? $model->jenis]);
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_unit' => app(UnitService::class)->label($model->unit), 'id_bank' => app(BankService::class)->label($model->bank)];
    }

    public function salin(): JsonResponse
    {
        $hasil = app(RekeningSkpdService::class)->salinTahunLalu();

        return response()->json(['message' => "{$hasil['disalin']} rekening disalin"
            .($hasil['dilewati'] > 0 ? ", {$hasil['dilewati']} dilewati (unit tidak ada pada TA ini, di luar cakupan, sudah punya rekening, atau nomor sudah terdaftar)." : '.')]);
    }
}
