<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\KontrakRequest;
use App\Models\Organisasi\Unit;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\KontrakService;
use App\Services\Penatausahaan\PihakKetigaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 11d (F13): kontrak per unit & sub kegiatan DPA aktif (PPK-SKPD). */
class KontrakController extends MasterDataController
{
    protected string $route = 'penatausahaan.kontrak';

    protected string|array $izin = 'kontrak';

    protected function service(): MasterDataService
    {
        return $this->kontrak();
    }

    private function kontrak(): KontrakService
    {
        return app(KontrakService::class);
    }

    protected function request(): string
    {
        return KontrakRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Kontrak',
            'breadcrumb' => ['Data Penatausahaan', 'Kontrak'],
            'ukuran_modal' => 'mw-900px',
            'kolom' => [
                ['data' => 'nomor_kontrak', 'judul' => 'Nomor Kontrak', 'urut' => 'kontrak.nomor_kontrak', 'format' => 'kode'],
                ['data' => 'tanggal_teks', 'judul' => 'Tanggal', 'urut' => 'kontrak.tanggal_kontrak'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '200px'],
                ['data' => 'sub_teks', 'judul' => 'Sub Kegiatan', 'urut' => 'sub_kegiatan.kode_lengkap', 'lebar' => '250px'],
                ['data' => 'pihak_ketiga.nama', 'judul' => 'Pihak Ketiga', 'urut' => 'pihak_ketiga.nama'],
                ['data' => 'nilai_kontrak', 'judul' => 'Nilai Kontrak', 'urut' => 'kontrak.nilai_kontrak', 'format' => 'uang'],
                ['data' => 'realisasi', 'judul' => 'Realisasi (SP2D)', 'format' => 'uang'],
                ['data' => 'sisa', 'judul' => 'Sisa', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'kontrak.status'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'id_sub_kegiatan', 'label' => 'Sub kegiatan (DPA aktif)', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.kontrak.sub-kegiatan',
                    'param' => ['unit' => 'id_unit'], 'wajib' => true, 'lebar' => 6, 'bantuan' => 'Pilih unit dahulu; hanya sub kegiatan ber-DPA sah pada jadwal DPA aktif.'],
                ['nama' => 'id_pihak_ketiga', 'label' => 'Pihak ketiga', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.pihak-ketiga.opsi',
                    'filter_tetap' => ['status' => 1], 'wajib' => true, 'lebar' => 6],
                ['nama' => 'nomor_kontrak', 'label' => 'Nomor kontrak', 'tipe' => 'text', 'wajib' => true, 'maks' => 100, 'lebar' => 6],
                ['nama' => 'tanggal_kontrak', 'label' => 'Tanggal kontrak', 'tipe' => 'tanggal', 'wajib' => true, 'lebar' => 4],
                ['nama' => 'tanggal_mulai', 'label' => 'Tanggal mulai', 'tipe' => 'tanggal', 'lebar' => 4],
                ['nama' => 'tanggal_selesai', 'label' => 'Tanggal selesai', 'tipe' => 'tanggal', 'lebar' => 4],
                ['nama' => 'nilai_kontrak', 'label' => 'Nilai kontrak', 'tipe' => 'uang', 'wajib' => true, 'lebar' => 6,
                    'bantuan' => 'Σ kontrak aktif/selesai per sub kegiatan tidak melebihi anggaran DPA.'],
                ['nama' => 'status', 'label' => 'Status', 'tipe' => 'select', 'opsi' => KontrakService::STATUS, 'wajib' => true, 'bawaan' => 'aktif', 'lebar' => 6],
            ],
            'filter' => [
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => KontrakService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        $realisasi = (string) ($model->realisasi ?? '0');

        return array_merge(parent::baris($model), [
            'tanggal_teks' => $model->tanggal_kontrak->format('d-m-Y')
                .($model->tanggal_mulai ? ' · '.$model->tanggal_mulai->format('d-m-Y').' s.d. '.($model->tanggal_selesai?->format('d-m-Y') ?? '…') : ''),
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'sub_teks' => $model->subKegiatan->kode_lengkap.' '.$model->subKegiatan->nama_sub_kegiatan,
            'realisasi' => $realisasi,
            'sisa' => bcsub((string) $model->nilai_kontrak, $realisasi, 2),
            'status_teks' => KontrakService::STATUS[$model->status] ?? $model->status,
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_unit' => app(UnitService::class)->label($model->unit),
            'id_sub_kegiatan' => $model->subKegiatan->kode_lengkap.' '.$model->subKegiatan->nama_sub_kegiatan,
            'id_pihak_ketiga' => app(PihakKetigaService::class)->label($model->pihakKetiga),
        ];
    }

    /** Pilihan sub kegiatan: ?filter[unit]=id → sub kegiatan ber-DPA sah pada jadwal DPA aktif. */
    public function subKegiatan(Request $request): JsonResponse
    {
        $unit = (int) data_get($request->input('filter', []), 'unit', 0);
        $boleh = $unit > 0 && Unit::query()->aksesUnit()->whereKey($unit)->exists();
        $hasil = ! $boleh ? collect() : $this->kontrak()->subKegiatanDpa($unit, (string) $request->input('q', ''))
            ->map(fn ($r) => ['id' => $r->id_sub_kegiatan,
                'text' => $r->kode_lengkap.' '.$r->nama_sub_kegiatan.' (DPA Rp '.number_format((float) $r->anggaran, 0, ',', '.').')']);

        return response()->json(['results' => $hasil->values()]);
    }
}
