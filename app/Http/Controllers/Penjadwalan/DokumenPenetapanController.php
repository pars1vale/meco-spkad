<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penjadwalan\DokumenPenetapanRequest;
use App\Models\Penjadwalan\DokumenPenetapan;
use App\Services\MasterData\MasterDataService;
use App\Services\Penjadwalan\DokumenPenetapanService;
use App\Services\Penjadwalan\JadwalService;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DokumenPenetapanController extends MasterDataController
{
    public const IZIN = ['view' => 'dokumen-penetapan.view', 'create' => 'dokumen-penetapan.edit', 'edit' => 'dokumen-penetapan.edit', 'delete' => 'dokumen-penetapan.edit'];

    protected string $route = 'penjadwalan.dokumen-penetapan';

    protected string|array $izin = self::IZIN;

    protected function service(): MasterDataService
    {
        return app(DokumenPenetapanService::class);
    }

    protected function request(): string
    {
        return DokumenPenetapanRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Dokumen Penetapan',
            'breadcrumb' => ['Penjadwalan', 'Dokumen Penetapan'],
            'aksi' => ['unduh' => ['label' => 'Unduh PDF', 'ikon' => 'ki-file-down', 'tautan' => true]],
            'kolom' => [
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'dokumen_penetapan.jenis'],
                ['data' => 'nomor', 'judul' => 'Nomor', 'urut' => 'dokumen_penetapan.nomor', 'lebar' => '150px'],
                ['data' => 'tanggal_teks', 'judul' => 'Tanggal', 'urut' => 'dokumen_penetapan.tanggal'],
                ['data' => 'jadwal.nama_jadwal', 'judul' => 'Jadwal'],
            ],
            'form' => [
                ['nama' => 'id_jadwal', 'label' => 'Jadwal', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.jadwal.opsi', 'wajib' => true],
                ['nama' => 'jenis', 'label' => 'Jenis dokumen', 'tipe' => 'select', 'opsi' => DokumenPenetapanService::JENIS, 'wajib' => true],
                ['nama' => 'nomor', 'label' => 'Nomor', 'tipe' => 'text', 'wajib' => true, 'lebar' => 6, 'maks' => 100],
                ['nama' => 'tanggal', 'label' => 'Tanggal', 'tipe' => 'tanggal', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'berkas', 'label' => 'Berkas PDF (maks. 10 MB)', 'tipe' => 'file', 'accept' => 'application/pdf'],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => DokumenPenetapanService::JENIS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'jenis_teks' => DokumenPenetapanService::JENIS[$model->jenis],
            'tanggal_teks' => $model->tanggal->format('d-m-Y'),
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        return $model->file_path ? ['unduh' => route('penjadwalan.dokumen-penetapan.unduh', $model->id)] : [];
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_jadwal' => app(JadwalService::class)->label($model->jadwal),
            'berkas' => $model->file_path ? basename($model->file_path) : null,
        ];
    }

    public function unduh(int $id): BinaryFileResponse
    {
        $dokumen = DokumenPenetapan::query()->whereHas('jadwal', fn ($q) => $q->where('tahun_anggaran', session('tahun_anggaran')))->findOrFail($id);
        [$path, $nama] = app(DokumenPenetapanService::class)->berkas($dokumen);

        return response()->download($path, $nama, ['Content-Type' => 'application/pdf']);
    }
}
