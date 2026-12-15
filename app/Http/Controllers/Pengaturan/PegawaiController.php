<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Pengaturan\PegawaiRequest;
use App\Services\Kepegawaian\PegawaiService;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Referensi\PangkatGolonganService;
use Illuminate\Database\Eloquent\Model;

class PegawaiController extends MasterDataController
{
    protected string $route = 'pengaturan.pegawai';

    protected string|array $izin = 'pegawai';

    protected function service(): MasterDataService
    {
        return app(PegawaiService::class);
    }

    protected function request(): string
    {
        return PegawaiRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Pegawai',
            'breadcrumb' => ['Pengaturan', 'Pegawai'],
            'ukuran_modal' => 'mw-900px',
            'kolom' => [
                ['data' => 'nama', 'judul' => 'Nama', 'urut' => 'pegawai_profil.nama', 'lebar' => '200px'],
                ['data' => 'nip', 'judul' => 'NIP', 'urut' => 'pegawai_profil.nip', 'format' => 'kode'],
                ['data' => 'pangkat', 'judul' => 'Pangkat/Gol.'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '200px'],
                ['data' => 'jabatan_teks', 'judul' => 'Jabatan'],
                ['data' => 'atasan_teks', 'judul' => 'Atasan'],
                ['data' => 'nik_samar', 'judul' => 'NIK'],
                ['data' => 'status_aktif', 'judul' => 'Status', 'format' => 'aktif', 'urut' => 'pegawai.status'],
            ],
            'form' => [
                ['nama' => 'nama', 'label' => 'Nama lengkap', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'nip', 'label' => 'NIP', 'tipe' => 'text', 'maks' => 30, 'lebar' => 6,
                    'bantuan' => 'NIP yang sudah terdaftar akan memakai profil yang ada (mis. pegawai TA sebelumnya).'],
                ['nama' => 'id_pangkat_golongan', 'label' => 'Pangkat/golongan', 'tipe' => 'select-ajax', 'sumber' => 'referensi.pangkat-golongan.opsi', 'lebar' => 6],
                ['nama' => 'tanggal_lahir', 'label' => 'Tanggal lahir', 'tipe' => 'tanggal', 'lebar' => 6],
                ['nama' => 'nik', 'label' => 'NIK', 'tipe' => 'text', 'maks' => 30, 'lebar' => 6, 'bantuan' => 'Disimpan terenkripsi.'],
                ['nama' => 'npwp', 'label' => 'NPWP', 'tipe' => 'text', 'maks' => 30, 'lebar' => 6, 'bantuan' => 'Disimpan terenkripsi.'],
                ['nama' => 'alamat', 'label' => 'Alamat', 'tipe' => 'textarea'],
                ['nama' => 'id_unit', 'label' => 'Unit penempatan (TA aktif)', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'id_jabatan', 'label' => 'Jabatan', 'tipe' => 'select-ajax', 'sumber' => 'referensi.jabatan.opsi', 'lebar' => 6],
                ['nama' => 'id_atasan', 'label' => 'Atasan', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.pegawai.opsi', 'filter_tetap' => ['status' => 'aktif'], 'lebar' => 6],
                ['nama' => 'status', 'label' => 'Status', 'tipe' => 'select', 'opsi' => PegawaiService::STATUS, 'wajib' => true, 'bawaan' => 'aktif', 'lebar' => 6,
                    'bantuan' => 'Hanya pegawai aktif yang menentukan cakupan unit akun & dapat dipilih sebagai pejabat.'],
            ],
            'filter' => [
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => PegawaiService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        $p = $model->pegawaiProfil;

        return array_merge(parent::baris($model), [
            'nama' => $p->nama,
            'nip' => $p->nip ?? '-',
            'pangkat' => $p->pangkatGolongan ? $p->pangkatGolongan->kode_panggol : '-',
            'unit_teks' => $model->unit->nama_unit,
            'jabatan_teks' => $model->jabatan?->nama_jabatan ?? '-',
            'atasan_teks' => $model->atasan?->pegawaiProfil?->nama ?? '-',
            'nik_samar' => PegawaiService::samarkan($p->nik),
            'status_aktif' => $model->status === 'aktif',
        ]);
    }

    /** NIK & NPWP asli hanya untuk yang boleh mengubah; selainnya disamarkan. */
    protected function nilaiForm(Model $model): array
    {
        $p = $model->pegawaiProfil;
        $boleh = auth()->user()->can('pegawai.edit');

        return array_merge(parent::nilaiForm($model), [
            'nama' => $p->nama,
            'nip' => $p->nip,
            'id_pangkat_golongan' => $p->id_pangkat_golongan,
            'tanggal_lahir' => $p->tanggal_lahir?->format('Y-m-d'),
            'nik' => $boleh ? $p->nik : PegawaiService::samarkan($p->nik),
            'npwp' => $boleh ? $p->npwp : PegawaiService::samarkan($p->npwp),
            'alamat' => $p->alamat,
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_pangkat_golongan' => $model->pegawaiProfil->pangkatGolongan ? app(PangkatGolonganService::class)->label($model->pegawaiProfil->pangkatGolongan) : null,
            'id_unit' => app(UnitService::class)->label($model->unit),
            'id_jabatan' => $model->jabatan?->nama_jabatan,
            'id_atasan' => $model->atasan ? $this->service()->label($model->atasan) : null,
        ];
    }
}
