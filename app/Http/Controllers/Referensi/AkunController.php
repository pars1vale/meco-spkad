<?php

namespace App\Http\Controllers\Referensi;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\AkunRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\AkunService;
use Illuminate\Database\Eloquent\Model;

class AkunController extends MasterDataController
{
    protected string $route = 'referensi.akun';

    protected string|array $izin = 'referensi';

    protected function service(): MasterDataService
    {
        return app(AkunService::class);
    }

    protected function request(): string
    {
        return AkunRequest::class;
    }

    protected function tampilan(): array
    {
        $flag = collect(AkunService::FLAG)->map(fn ($label, $nama) => ['nama' => $nama, 'label' => $label, 'tipe' => 'switch', 'lebar' => 4])->values()->all();

        return [
            'judul' => 'Akun / Rekening',
            'breadcrumb' => ['Referensi', 'Akun'],
            'ukuran_modal' => 'mw-900px',
            'kolom' => [
                ['data' => 'kode_akun', 'judul' => 'Kode', 'urut' => 'akun.kode_akun', 'format' => 'kode', 'lebar' => '150px'],
                ['data' => 'nama_akun', 'judul' => 'Nama Akun', 'urut' => 'akun.nama_akun', 'lebar' => '300px'],
                ['data' => 'level', 'judul' => 'Level', 'urut' => 'akun.level'],
                ['data' => 'jenis_akun', 'judul' => 'Jenis', 'urut' => 'akun.jenis_akun'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif'],
            ],
            'form' => array_merge([
                ['nama' => 'id_induk', 'label' => 'Akun induk', 'tipe' => 'select-ajax', 'sumber' => 'referensi.akun.opsi',
                    'bantuan' => 'Kosongkan hanya untuk akun level 1. Level dan jenis akun mengikuti induk.'],
                ['nama' => 'kode_akun', 'label' => 'Kode akun', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6, 'maks' => 50],
                ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true, 'lebar' => 6],
                ['nama' => 'nama_akun', 'label' => 'Nama akun', 'tipe' => 'textarea', 'wajib' => true],
            ], $flag),
            'filter' => [
                ['nama' => 'jenis_akun', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => ['pendapatan' => 'Pendapatan', 'belanja' => 'Belanja', 'pembiayaan' => 'Pembiayaan', 'lainnya' => 'Di luar LRA']],
                ['nama' => 'level', 'label' => 'Semua level', 'tipe' => 'select', 'opsi' => array_combine(range(1, 6), array_map(fn ($l) => "Level $l", range(1, 6)))],
                ['nama' => 'active', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => ['1' => 'Aktif', '0' => 'Nonaktif']],
            ],
        ];
    }

    protected function teksPilihan(Model $model): array
    {
        return $model->induk ? ['id_induk' => $this->service()->label($model->induk)] : [];
    }
}
