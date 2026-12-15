<?php

namespace App\Http\Controllers\Penjadwalan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penjadwalan\JadwalRequest;
use App\Models\Penjadwalan\Jadwal;
use App\Services\MasterData\MasterDataService;
use App\Services\Penjadwalan\JadwalService;
use App\Services\Penjadwalan\PeriodeRpjmdService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

class JadwalController extends MasterDataController
{
    protected string $route = 'penjadwalan.jadwal';

    protected string|array $izin = 'jadwal';

    protected function service(): MasterDataService
    {
        return app(JadwalService::class);
    }

    protected function request(): string
    {
        return JadwalRequest::class;
    }

    protected function tampilan(): array
    {
        $flag = collect(JadwalService::FLAG)
            ->map(fn ($label, $nama) => ['nama' => $nama, 'label' => $label, 'tipe' => 'switch', 'lebar' => 4, 'hanya_saat_ubah' => true])
            ->values()->all();

        $aksi = collect(JadwalService::TRANSISI)->map(fn ($t) => ['label' => $t[2], 'ikon' => match ($t[1]) {
            'aktif' => 'ki-lock-2', 'ditutup' => 'ki-lock', 'dikunci' => 'ki-shield-tick',
        }, 'warna' => $t[1] === 'dikunci' ? 'danger' : 'success', 'konfirmasi' => $t[2].'?'])->all();
        $aksi['dpa-aktif'] = ['label' => 'Jadikan DPA aktif', 'ikon' => 'ki-verify', 'warna' => 'info',
            'konfirmasi' => 'Penatausahaan TA ini akan memakai DPA dari jadwal ini.'];

        return [
            'judul' => 'Jadwal',
            'breadcrumb' => ['Penjadwalan', 'Jadwal'],
            'ukuran_modal' => 'mw-800px',
            'aksi' => $aksi,
            'kolom' => [
                ['data' => 'nama_jadwal', 'judul' => 'Nama Jadwal', 'urut' => 'jadwal.nama_jadwal', 'lebar' => '200px'],
                ['data' => 'tahap.nama_tahap', 'judul' => 'Tahap'],
                ['data' => 'periode', 'judul' => 'Waktu', 'urut' => 'jadwal.waktu_mulai', 'lebar' => '150px'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'jadwal.status'],
                ['data' => 'izin_input', 'judul' => 'Input Dibuka'],
                ['data' => 'is_dpa_aktif', 'judul' => 'DPA Aktif', 'format' => 'ya'],
            ],
            'form' => array_merge([
                ['nama' => 'id_tahap', 'label' => 'Tahap', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.tahap.opsi', 'wajib' => true, 'lebar' => 6,
                    'bantuan' => 'Izin input awal mengikuti bawaan tahap; dapat diubah setelah disimpan.'],
                ['nama' => 'id_sub_tahap', 'label' => 'Sub tahap', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.sub-tahap.opsi', 'param' => ['tahap' => 'id_tahap'], 'lebar' => 6],
                ['nama' => 'nama_jadwal', 'label' => 'Nama jadwal', 'tipe' => 'text', 'wajib' => true],
                ['nama' => 'waktu_mulai', 'label' => 'Waktu mulai', 'tipe' => 'waktu', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'waktu_selesai', 'label' => 'Waktu selesai', 'tipe' => 'waktu', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'id_jadwal_sumber', 'label' => 'Jadwal sumber', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.jadwal.opsi', 'lebar' => 6,
                    'bantuan' => 'Jadwal asal (mis. Murni untuk Pergeseran/Perubahan).'],
                ['nama' => 'id_periode_rpjmd', 'label' => 'Periode RPJMD', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.periode-rpjmd.opsi', 'lebar' => 6],
                ['nama' => 'metode_penyusunan', 'label' => 'Metode penyusunan', 'tipe' => 'text', 'maks' => 50],
            ], $flag),
            'filter' => [
                ['nama' => 'tahap', 'label' => 'Semua tahap', 'tipe' => 'select-ajax', 'sumber' => 'penjadwalan.tahap.opsi'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => JadwalService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        $izinInput = collect(JadwalService::FLAG)->filter(fn ($l, $f) => $model->getAttribute($f))
            ->map(fn ($l) => str_replace('Input ', '', $l))->implode(', ');

        return array_merge(parent::baris($model), [
            'periode' => $model->waktu_mulai->format('d-m-Y H:i').' s.d. '.$model->waktu_selesai->format('d-m-Y H:i'),
            'status_teks' => JadwalService::STATUS[$model->status],
            'izin_input' => $izinInput ?: '-',
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $user = auth()->user();
        $aksi = [];

        if ($user->can('jadwal.ubah-status')) {
            foreach (JadwalService::TRANSISI as $nama => [$dari]) {
                if (in_array($model->status, $dari, true)) {
                    $aksi[$nama] = route('penjadwalan.jadwal.status', [$model->id, $nama]);
                }
            }
        }
        if ($user->can('jadwal.set-dpa-aktif') && $model->status === 'dikunci' && ! $model->is_dpa_aktif) {
            $aksi['dpa-aktif'] = route('penjadwalan.jadwal.dpa-aktif', $model->id);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => $model->status !== 'dikunci', 'delete' => $model->status === 'draft'];
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_tahap' => $model->tahap?->nama_tahap,
            'id_sub_tahap' => $model->subTahap?->nama_sub_tahap,
            'id_jadwal_sumber' => $model->jadwalSumber ? $this->service()->label($model->jadwalSumber) : null,
            'id_periode_rpjmd' => $model->periodeRpjmd ? app(PeriodeRpjmdService::class)->label($model->periodeRpjmd) : null,
        ];
    }

    public function status(int $id, string $aksi): JsonResponse
    {
        abort_unless(isset(JadwalService::TRANSISI[$aksi]), 404);
        $jadwal = app(JadwalService::class)->ubahStatus(Jadwal::query()->where('tahun_anggaran', session('tahun_anggaran'))->findOrFail($id), $aksi);

        return response()->json(['message' => JadwalService::TRANSISI[$aksi][2].' berhasil: '.$jadwal->nama_jadwal.' kini '.JadwalService::STATUS[$jadwal->status].'.']);
    }

    public function dpaAktif(int $id): JsonResponse
    {
        $jadwal = app(JadwalService::class)->jadikanDpaAktif(Jadwal::query()->where('tahun_anggaran', session('tahun_anggaran'))->findOrFail($id));

        return response()->json(['message' => "\"{$jadwal->nama_jadwal}\" kini menjadi DPA aktif TA {$jadwal->tahun_anggaran}."]);
    }
}
