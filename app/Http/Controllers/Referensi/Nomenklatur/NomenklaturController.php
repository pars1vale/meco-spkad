<?php

namespace App\Http\Controllers\Referensi\Nomenklatur;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Referensi\NomenklaturRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\Nomenklatur\NomenklaturService;
use Illuminate\Database\Eloquent\Model;

/** Halaman nomenklatur; subkelas hanya menyebut service, judul, dan route induk. */
abstract class NomenklaturController extends MasterDataController
{
    protected string|array $izin = 'referensi';

    protected string $judul;

    /** Nama route pilihan induk, mis. 'referensi.urusan.opsi' */
    protected ?string $routeInduk = null;

    abstract public function nomenklatur(): NomenklaturService;

    protected function service(): MasterDataService
    {
        return $this->nomenklatur();
    }

    protected function request(): string
    {
        return NomenklaturRequest::class;
    }

    protected function tampilan(): array
    {
        $d = $this->nomenklatur()->definisi();
        $tabel = $this->nomenklatur()->tabel();
        $induk = $d['induk'] ?? null;

        $form = [];
        if ($induk) {
            $form[] = ['nama' => $induk['fk'], 'label' => $induk['label'], 'tipe' => 'select-ajax', 'sumber' => $this->routeInduk, 'wajib' => true];
        }
        $form[] = ['nama' => $d['kode'], 'label' => isset($d['kode_lengkap']) ? 'Kode (tanpa kode kegiatan)' : 'Kode', 'tipe' => 'text', 'wajib' => true, 'maks' => 50,
            'bantuan' => $induk ? (isset($d['kode_lengkap']) ? 'Contoh: 0001. Kode lengkap dibentuk otomatis dari kode kegiatan.' : 'Diawali kode '.strtolower($induk['label']).', contoh 1.01.02') : null];
        $form[] = ['nama' => $d['nama'], 'label' => 'Nama', 'tipe' => 'textarea', 'wajib' => true];
        $form[] = ['nama' => 'berlaku_dari', 'label' => 'Berlaku dari (tahun)', 'tipe' => 'tahun', 'wajib' => true, 'lebar' => 6, 'bawaan' => session('tahun_anggaran')];
        $form[] = ['nama' => 'berlaku_sampai', 'label' => 'Berlaku sampai (tahun)', 'tipe' => 'tahun', 'lebar' => 6, 'bantuan' => 'Kosongkan bila masih berlaku.'];
        $form[] = ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true];

        $filter = [];
        if ($induk) {
            $filter[] = ['nama' => 'induk', 'label' => 'Semua '.strtolower($induk['label']), 'tipe' => 'select-ajax', 'sumber' => $this->routeInduk];
        }
        $filter[] = ['nama' => 'berlaku', 'label' => 'Masa berlaku', 'tipe' => 'select', 'bawaan' => 'tahun',
            'opsi' => ['tahun' => 'Berlaku TA '.session('tahun_anggaran'), 'semua' => 'Semua tahun']];
        $filter[] = ['nama' => 'active', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => ['1' => 'Aktif', '0' => 'Nonaktif']];

        $kode = $d['kode_lengkap'] ?? $d['kode'];
        $kolom = [
            ['data' => $kode, 'judul' => 'Kode', 'urut' => "$tabel.$kode", 'format' => 'kode', 'lebar' => '125px'],
            ['data' => $d['nama'], 'judul' => 'Nama', 'urut' => "$tabel.{$d['nama']}", 'lebar' => '300px'],
        ];
        if ($induk) {
            $kolom[] = ['data' => 'induk', 'judul' => $induk['label'], 'lebar' => '200px'];
        }
        $kolom[] = ['data' => 'berlaku', 'judul' => 'Berlaku', 'urut' => "$tabel.berlaku_dari"];
        $kolom[] = ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif'];

        return [
            'judul' => $this->judul,
            'breadcrumb' => ['Referensi', $this->judul],
            'kolom' => $kolom,
            'form' => $form,
            'filter' => $filter,
        ];
    }

    protected function baris(Model $model): array
    {
        $d = $this->nomenklatur()->definisi();
        $baris = parent::baris($model);
        $baris['berlaku'] = $model->berlaku_dari.' – '.($model->berlaku_sampai ?? 'sekarang');

        if (isset($d['induk'])) {
            $induk = $model->getRelation($d['induk']['relasi']);
            $baris['induk'] = $induk ? $induk->getAttribute($d['induk']['kode']) : null;
        }

        return $baris;
    }

    protected function teksPilihan(Model $model): array
    {
        $d = $this->nomenklatur()->definisi();

        if (! isset($d['induk']) || ! $induk = $model->getRelationValue($d['induk']['relasi'])) {
            return [];
        }

        return [$d['induk']['fk'] => app($this->serviceInduk())->label($induk)];
    }

    /** @return class-string<NomenklaturService> */
    protected function serviceInduk(): string
    {
        return '';
    }
}
