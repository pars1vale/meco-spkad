<?php

namespace App\Http\Controllers\Penganggaran;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penganggaran\RkaNonBelanjaRequest;
use App\Models\Penjadwalan\Jadwal;
use App\Services\Organisasi\UnitService;
use App\Services\Penganggaran\RenjaService;
use App\Services\Penganggaran\RkaNonBelanjaService;
use App\Services\Referensi\SumberDanaService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dasar halaman RKA pendapatan & RKA pembiayaan (langkah 8d). */
abstract class RkaNonBelanjaController extends MasterDataController
{
    /** 'rka-pendapatan' | 'rka-pembiayaan' */
    abstract protected function modul(): string;

    abstract protected function judul(): string;

    abstract protected function rka(): RkaNonBelanjaService;

    protected function service(): RkaNonBelanjaService
    {
        return $this->rka();
    }

    protected function request(): string
    {
        return RkaNonBelanjaRequest::class;
    }

    /** Kolom / filter tambahan subkelas. */
    protected function kolomTambahan(): array
    {
        return [];
    }

    protected function filterTambahan(): array
    {
        return [];
    }

    protected function tampilan(): array
    {
        $m = $this->modul();
        $t = $this->rka()->tabel();
        $jadwal = app(RenjaService::class)->jadwalAktif();
        $tombol = [];
        if ($jadwal && auth()->user()->can("$m.ajukan")) {
            $tombol[] = ['label' => 'Ajukan semua draft', 'ikon' => 'ki-send', 'url' => route("penganggaran.$m.ajukan-semua"),
                'konfirmasi' => "Semua baris draft/ditolak pada jadwal \"{$jadwal->nama_jadwal}\" dalam cakupan Anda akan diajukan ke TAPD."];
        }

        return [
            'judul' => $this->judul(),
            'breadcrumb' => ['Penganggaran', $this->judul()],
            'ukuran_modal' => 'mw-750px',
            'tombol' => $tombol,
            'aksi' => [
                'ajukan' => ['label' => 'Ajukan', 'ikon' => 'ki-send', 'warna' => 'success', 'konfirmasi' => 'Ajukan baris ini ke TAPD?'],
            ],
            'kolom' => array_merge([
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '175px'],
                ['data' => 'akun_teks', 'judul' => 'Akun', 'urut' => 'akun.kode_akun', 'lebar' => '250px'],
                ['data' => 'uraian', 'judul' => 'Uraian', 'urut' => $t.'.uraian'],
            ], $this->kolomTambahan(), [
                ['data' => 'sumber_dana_teks', 'judul' => 'Sumber Dana'],
                ['data' => 'nilai', 'judul' => 'Nilai', 'format' => 'uang', 'urut' => $t.'.nilai'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => $t.'.status'],
            ]),
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'kunci_saat_ubah' => true,
                    'bantuan' => 'Baris baru masuk ke jadwal aktif'.($jadwal ? ": {$jadwal->nama_jadwal}." : ' (belum ada).')],
                ['nama' => 'id_akun', 'label' => 'Akun', 'tipe' => 'select-ajax', 'sumber' => "penganggaran.$m.opsi-akun", 'wajib' => true],
                ['nama' => 'uraian', 'label' => 'Uraian', 'tipe' => 'textarea', 'wajib' => true],
                ['nama' => 'nilai', 'label' => 'Nilai', 'tipe' => 'uang', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'id_sumber_dana', 'label' => 'Sumber dana', 'tipe' => 'select-ajax', 'sumber' => 'referensi.sumber-dana.opsi', 'lebar' => 6],
                ['nama' => 'keterangan', 'label' => 'Keterangan', 'tipe' => 'textarea'],
            ],
            'filter' => array_merge([
                ['nama' => 'jadwal', 'label' => 'Semua jadwal', 'tipe' => 'select', 'bawaan' => app(RenjaService::class)->jadwalDefault()?->id,
                    'opsi' => Jadwal::query()->where('tahun_anggaran', session('tahun_anggaran'))->orderByDesc('waktu_mulai')->pluck('nama_jadwal', 'id')->all()],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
            ], $this->filterTambahan(), [
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => RenjaService::STATUS],
            ]),
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'unit_teks' => $model->unit->nama_unit,
            'akun_teks' => $model->akun->kode_akun.' '.$model->akun->nama_akun,
            'sumber_dana_teks' => $model->sumberDana?->nama_dana ?? '-',
            'status_teks' => (RenjaService::STATUS[$model->status] ?? $model->status).($model->status === 'ditolak'
                ? ': '.$model->approvalLogs()->reorder()->where('langkah', 'tolak')->latest('id')->value('catatan') : ''),
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        return in_array('ajukan', app(DokumenWorkflowService::class)->aksiTersedia($model), true)
            ? ['ajukan' => route("penganggaran.{$this->modul()}.ajukan", $model->id)] : [];
    }

    protected function bolehBaris(Model $model): array
    {
        $boleh = $this->rka()->bolehUbah($model);

        return ['edit' => $boleh, 'delete' => $boleh];
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_unit' => app(UnitService::class)->label($model->unit),
            'id_akun' => $model->akun->kode_akun.' '.$model->akun->nama_akun,
            'id_sumber_dana' => $model->sumberDana ? app(SumberDanaService::class)->label($model->sumberDana) : null,
        ];
    }

    public function opsiAkun(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->rka()->opsiAkun(trim((string) $request->query('q', '')))]);
    }

    public function ajukan(int $id): JsonResponse
    {
        $m = $this->rka()->ajukan($this->rka()->cari($id));

        return response()->json(['message' => '"'.$this->rka()->label($m).'" diajukan ke TAPD.']);
    }

    public function ajukanSemua(Request $request): JsonResponse
    {
        $h = $this->rka()->ajukanSemua($request->integer('unit') ?: null);
        if ($h['diajukan'] === 0 && $h['alasan']) {
            return response()->json(['message' => "Tidak ada baris yang dapat diajukan. {$h['alasan']}"], 422);
        }

        return response()->json(['message' => "{$h['diajukan']} baris diajukan, {$h['dilewati']} dilewati.".($h['alasan'] ? " Contoh alasan dilewati: {$h['alasan']}" : '')]);
    }
}
