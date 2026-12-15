<?php

namespace App\Http\Controllers\StandarHarga;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\StandarHarga\StandarHargaRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\AkunService;
use App\Services\Referensi\SatuanService;
use App\Services\StandarHarga\KelompokStandarHargaService;
use App\Services\StandarHarga\StandarHargaService;
use Illuminate\Database\Eloquent\Model;

class StandarHargaController extends MasterDataController
{
    protected string $route = 'standar-harga.item';

    protected string|array $izin = 'standar-harga';

    protected function service(): MasterDataService
    {
        return app(StandarHargaService::class);
    }

    protected function request(): string
    {
        return StandarHargaRequest::class;
    }

    protected function tampilan(): array
    {
        $akunBelanja = ['jenis_akun' => 'belanja', 'level' => 6];

        return [
            'judul' => 'Standar Harga',
            'breadcrumb' => ['Standar Harga', 'SSH / HSPK / ASB / SBU'],
            'ukuran_modal' => 'mw-900px',
            'kolom' => [
                ['data' => 'kode_standar_harga', 'judul' => 'Kode', 'urut' => 'standar_harga.kode_standar_harga', 'format' => 'kode', 'lebar' => '150px'],
                ['data' => 'nama_standar_harga', 'judul' => 'Nama', 'urut' => 'standar_harga.nama_standar_harga', 'lebar' => '250px'],
                ['data' => 'spesifikasi', 'judul' => 'Spesifikasi', 'lebar' => '150px'],
                ['data' => 'satuan.nama_satuan', 'judul' => 'Satuan'],
                ['data' => 'harga', 'judul' => 'Harga (Rp)', 'urut' => 'standar_harga.harga', 'format' => 'uang'],
                ['data' => 'tipe_standar_harga', 'judul' => 'Tipe', 'urut' => 'standar_harga.tipe_standar_harga'],
                ['data' => 'akun_belanja_count', 'judul' => 'Rekening', 'format' => 'angka'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif'],
            ],
            'form' => [
                ['nama' => 'tipe_standar_harga', 'label' => 'Tipe', 'tipe' => 'select', 'opsi' => StandarHargaService::TIPE, 'wajib' => true, 'lebar' => 4, 'bawaan' => 'SSH'],
                ['nama' => 'id_kel_standar_harga', 'label' => 'Kelompok', 'tipe' => 'select-ajax', 'sumber' => 'standar-harga.kelompok.opsi', 'wajib' => true, 'lebar' => 8],
                ['nama' => 'kode_standar_harga', 'label' => 'Kode', 'tipe' => 'text', 'lebar' => 6, 'maks' => 50,
                    'bantuan' => 'Kosongkan untuk dibuat otomatis (kode kelompok + nomor urut).'],
                ['nama' => 'id_satuan', 'label' => 'Satuan', 'tipe' => 'select-ajax', 'sumber' => 'referensi.satuan.opsi', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'nama_standar_harga', 'label' => 'Nama', 'tipe' => 'textarea', 'wajib' => true],
                ['nama' => 'spesifikasi', 'label' => 'Spesifikasi', 'tipe' => 'textarea'],
                ['nama' => 'harga', 'label' => 'Harga satuan (Rp)', 'tipe' => 'uang', 'wajib' => true, 'lebar' => 4],
                ['nama' => 'tkdn', 'label' => 'TKDN (%)', 'tipe' => 'number', 'lebar' => 4],
                ['nama' => 'jenis_produk', 'label' => 'Jenis produk', 'tipe' => 'text', 'lebar' => 4, 'maks' => 100],
                ['nama' => 'rekening', 'label' => 'Rekening belanja', 'tipe' => 'select-ajax-multi', 'sumber' => 'referensi.akun.opsi', 'filter_tetap' => $akunBelanja,
                    'bantuan' => 'Akun belanja level 6 yang boleh memakai standar harga ini di RKA.'],
                ['nama' => 'ket_teks', 'label' => 'Keterangan', 'tipe' => 'textarea'],
                ['nama' => 'is_pdn', 'label' => 'Produk dalam negeri', 'tipe' => 'switch', 'lebar' => 6],
                ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true, 'lebar' => 6],
            ],
            'filter' => [
                ['nama' => 'tipe', 'label' => 'Semua tipe', 'tipe' => 'select', 'opsi' => StandarHargaService::TIPE],
                ['nama' => 'kelompok', 'label' => 'Semua kelompok', 'tipe' => 'select-ajax', 'sumber' => 'standar-harga.kelompok.opsi'],
                ['nama' => 'akun', 'label' => 'Semua rekening', 'tipe' => 'select-ajax', 'sumber' => 'referensi.akun.opsi', 'filter_tetap' => $akunBelanja],
                ['nama' => 'active', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => ['1' => 'Aktif', '0' => 'Nonaktif']],
            ],
        ];
    }

    protected function nilaiForm(Model $model): array
    {
        return array_merge(parent::nilaiForm($model), ['rekening' => $model->akunBelanja()->pluck('akun.id')->all()]);
    }

    protected function teksPilihan(Model $model): array
    {
        $akun = app(AkunService::class);

        return [
            'id_kel_standar_harga' => app(KelompokStandarHargaService::class)->label($model->kelompokStandarHarga),
            'id_satuan' => app(SatuanService::class)->label($model->satuan),
            'rekening' => $model->akunBelanja->mapWithKeys(fn ($a) => [$a->id => $akun->label($a)])->all(),
        ];
    }
}
