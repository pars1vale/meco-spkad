<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penjadwalan\JadwalUnitRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penjadwalan\JadwalService;
use App\Services\Penjadwalan\JadwalUnitService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JadwalUnitController extends MasterDataController
{
    public const IZIN = ['view' => 'jadwal.view', 'create' => 'jadwal.perpanjangan-unit', 'edit' => 'jadwal.perpanjangan-unit', 'delete' => 'jadwal.perpanjangan-unit'];

    protected string $route = 'penjadwalan.jadwal-unit';

    protected string|array $izin = self::IZIN;

    protected function service(): MasterDataService
    {
        return app(JadwalUnitService::class);
    }

    protected function request(): string
    {
        return JadwalUnitRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Perpanjangan Jadwal per Unit',
            'breadcrumb' => ['Penjadwalan', 'Perpanjangan Unit'],
            'kolom' => [
                ['data' => 'jadwal.nama_jadwal', 'judul' => 'Jadwal', 'lebar' => '150px'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '250px'],
                ['data' => 'batas', 'judul' => 'Batas Baru', 'urut' => 'jadwal_unit.waktu_selesai_override'],
                ['data' => 'alasan', 'judul' => 'Alasan', 'lebar' => '200px'],
            ],
            'form' => [
                ['nama' => 'id_jadwal', 'label' => 'Jadwal', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.jadwal.opsi', 'wajib' => true],
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.jadwal-unit.opsi-unit', 'wajib' => true],
                ['nama' => 'waktu_selesai_override', 'label' => 'Batas waktu baru', 'tipe' => 'waktu', 'wajib' => true],
                ['nama' => 'alasan', 'label' => 'Alasan', 'tipe' => 'textarea', 'wajib' => true],
            ],
            'filter' => [
                ['nama' => 'jadwal', 'label' => 'Semua jadwal', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.jadwal.opsi'],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'unit_teks' => app(UnitService::class)->label($model->unit),
            'batas' => $model->waktu_selesai_override->format('d-m-Y H:i'),
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_jadwal' => app(JadwalService::class)->label($model->jadwal),
            'id_unit' => app(UnitService::class)->label($model->unit),
        ];
    }

    /** Pilihan unit (dipindah ke halaman Perangkat Daerah pada langkah 7d). */
    public function opsiUnit(Request $request): JsonResponse
    {
        return response()->json(['results' => app(UnitService::class)->opsi((string) $request->input('q', ''))]);
    }
}
