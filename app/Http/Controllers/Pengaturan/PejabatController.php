<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Pengaturan\PejabatRequest;
use App\Services\Kepegawaian\PegawaiService;
use App\Services\Kepegawaian\PejabatService;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use Illuminate\Database\Eloquent\Model;

class PejabatController extends MasterDataController
{
    public const IZIN = ['view' => 'pejabat.view', 'create' => 'pejabat.edit', 'edit' => 'pejabat.edit', 'delete' => 'pejabat.edit'];

    protected string $route = 'pengaturan.pejabat';

    protected string|array $izin = self::IZIN;

    protected function service(): MasterDataService
    {
        return app(PejabatService::class);
    }

    protected function request(): string
    {
        return PejabatRequest::class;
    }

    protected function tampilan(): array
    {
        $jabatan = PejabatService::opsiJabatan();

        return [
            'judul' => 'Pejabat Pengelola Keuangan',
            'breadcrumb' => ['Pengaturan', 'Pejabat Pengelola Keuangan'],
            'ukuran_modal' => 'mw-750px',
            'kolom' => [
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '200px'],
                ['data' => 'jabatan.nama_jabatan', 'judul' => 'Jabatan', 'urut' => 'jabatan.nama_jabatan'],
                ['data' => 'pejabat', 'judul' => 'Pejabat', 'urut' => 'pegawai_profil.nama', 'lebar' => '200px'],
                ['data' => 'periode', 'judul' => 'Masa Berlaku', 'urut' => 'unit_pejabat.berlaku_mulai'],
                ['data' => 'status_aktif', 'judul' => 'Status', 'format' => 'aktif', 'urut' => 'unit_pejabat.status'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'id_jabatan', 'label' => 'Jabatan', 'tipe' => 'select', 'opsi' => $jabatan, 'wajib' => true, 'lebar' => 6,
                    'bantuan' => 'PPKD/BUD/Kuasa BUD ditetapkan pada unit BKAD.'],
                ['nama' => 'id_pegawai', 'label' => 'Pegawai', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.pegawai.opsi', 'wajib' => true,
                    'filter_tetap' => ['status' => 'aktif'], 'param' => ['satu_skpd' => 'id_unit'], 'bantuan' => 'Pegawai aktif TA ini yang ditempatkan di SKPD yang sama dengan unit.'],
                ['nama' => 'berlaku_mulai', 'label' => 'Berlaku mulai', 'tipe' => 'tanggal', 'wajib' => true, 'lebar' => 4],
                ['nama' => 'berlaku_selesai', 'label' => 'Berlaku selesai', 'tipe' => 'tanggal', 'lebar' => 4, 'bantuan' => 'Kosongkan bila masih menjabat.'],
                ['nama' => 'status', 'label' => 'Status', 'tipe' => 'select', 'opsi' => PejabatService::STATUS, 'wajib' => true, 'bawaan' => 'aktif', 'lebar' => 4],
            ],
            'filter' => [
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'jabatan', 'label' => 'Semua jabatan', 'tipe' => 'select', 'opsi' => $jabatan],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => PejabatService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        $p = $model->pegawai->pegawaiProfil;

        return array_merge(parent::baris($model), [
            'unit_teks' => $model->unit->nama_unit,
            'pejabat' => $p->nama.($p->nip ? ' — '.$p->nip : ''),
            'periode' => $model->berlaku_mulai->format('d-m-Y').' s.d. '.($model->berlaku_selesai?->format('d-m-Y') ?? 'sekarang'),
            'status_aktif' => $model->status === 'aktif',
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_unit' => app(UnitService::class)->label($model->unit),
            'id_pegawai' => app(PegawaiService::class)->label($model->pegawai),
        ];
    }
}
