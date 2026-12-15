<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Pengaturan\PenomoranRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\PenomoranService;
use App\Services\Sistem\PenomoranTemplateService as T;
use Illuminate\Database\Eloquent\Model;

/** F17 Penomoran Dokumen: format nomor per jenis dokumen per TA. Nomor terakhir hanya-baca. */
class PenomoranController extends MasterDataController
{
    public const IZIN = ['view' => 'penomoran.view', 'create' => 'penomoran.edit', 'edit' => 'penomoran.edit', 'delete' => 'penomoran.edit'];

    protected string $route = 'pengaturan.penomoran';

    protected string|array $izin = self::IZIN;

    protected function service(): MasterDataService
    {
        return app(T::class);
    }

    protected function request(): string
    {
        return PenomoranRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Penomoran Dokumen',
            'breadcrumb' => ['Pengaturan', 'Penomoran Dokumen (F17)'],
            'ukuran_modal' => 'mw-750px',
            'kolom' => [
                ['data' => 'jenis', 'judul' => 'Dokumen', 'urut' => 'penomoran.jenis_dokumen', 'format' => 'kode'],
                ['data' => 'format_nomor', 'judul' => 'Format', 'lebar' => '200px'],
                ['data' => 'contoh', 'judul' => 'Contoh Nomor Berikutnya', 'lebar' => '200px'],
                ['data' => 'cakupan_teks', 'judul' => 'Cakupan'],
                ['data' => 'reset_teks', 'judul' => 'Reset'],
                ['data' => 'diberikan_teks', 'judul' => 'Nomor Diberikan'],
                ['data' => 'jumlah_terbit', 'judul' => 'Nomor Terbit', 'format' => 'angka', 'urut' => 'jumlah_terbit'],
            ],
            'form' => [
                ['nama' => 'jenis_dokumen', 'label' => 'Jenis dokumen', 'tipe' => 'select', 'opsi' => T::JENIS, 'wajib' => true, 'kunci_saat_ubah' => true, 'lebar' => 6],
                ['nama' => 'panjang_urut', 'label' => 'Panjang nomor urut', 'tipe' => 'number', 'wajib' => true, 'bawaan' => 4, 'lebar' => 6,
                    'bantuan' => 'Diisi nol di depan, mis. 4 → 0007.'],
                ['nama' => 'format_nomor', 'label' => 'Format nomor', 'tipe' => 'text', 'wajib' => true, 'maks' => 150, 'bawaan' => '{URUT}/{JENIS}/{KODE_UNIT}/{BULAN_ROMAWI}/{TAHUN}',
                    'bantuan' => 'Token: '.implode(' ', PenomoranService::TOKEN).'. {URUT} wajib; {JENIS} = jenis SPP/SPM (LS, UP, GU, TU).'],
                ['nama' => 'cakupan', 'label' => 'Cakupan urutan', 'tipe' => 'select', 'opsi' => T::CAKUPAN, 'wajib' => true, 'bawaan' => 'unit', 'lebar' => 6,
                    'bantuan' => 'Per unit wajib memuat {KODE_UNIT}.'],
                ['nama' => 'reset_periode', 'label' => 'Nomor urut diulang', 'tipe' => 'select', 'opsi' => T::RESET, 'wajib' => true, 'bawaan' => 'tahunan', 'lebar' => 6,
                    'bantuan' => 'Bulanan wajib memuat {BULAN} atau {BULAN_ROMAWI}.'],
                ['nama' => 'diberikan_saat', 'label' => 'Nomor diberikan', 'tipe' => 'select', 'opsi' => T::DIBERIKAN, 'wajib' => true, 'bawaan' => 'otorisasi',
                    'bantuan' => 'Bila tahap ini dilewati, nomor tetap diberikan pada persetujuan akhir. Cakupan & reset terkunci setelah ada nomor terbit.'],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'jenis' => T::JENIS[$model->jenis_dokumen],
            'contoh' => app(PenomoranService::class)->pratinjau($model),
            'cakupan_teks' => $model->cakupan === 'unit' ? 'Per unit' : 'Global',
            'reset_teks' => T::RESET[$model->reset_periode],
            'diberikan_teks' => T::DIBERIKAN[$model->diberikan_saat],
            'jumlah_terbit' => (int) $model->jumlah_terbit,
        ]);
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => true, 'delete' => (int) $model->jumlah_terbit === 0];
    }
}
