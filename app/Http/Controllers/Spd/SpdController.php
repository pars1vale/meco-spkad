<?php

namespace App\Http\Controllers\Spd;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Spd\SpdRequest;
use App\Models\Spd\Spd;
use App\Services\MasterData\MasterDataService;
use App\Services\Spd\KebijakanSpdService;
use App\Services\Spd\SpdService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 10: F18 Daftar SPD (+ buat/ubah header draft), F19 halaman rincian, aksi alur per baris. */
class SpdController extends MasterDataController
{
    protected string $route = 'spd';

    protected string|array $izin = ['view' => 'spd.view', 'create' => 'spd.create', 'edit' => 'spd.edit', 'delete' => 'spd.batal'];

    public const AKSI = [
        'ajukan' => ['label' => 'Ajukan ke BUD', 'ikon' => 'ki-send', 'warna' => 'success', 'konfirmasi' => 'Ajukan SPD ini untuk diotorisasi BUD?'],
        'kembalikan' => ['label' => 'Kembalikan', 'ikon' => 'ki-arrow-circle-left', 'warna' => 'warning', 'alasan' => true,
            'konfirmasi' => 'Kembalikan SPD ini ke penyusun (draft)?'],
        'otorisasi' => ['label' => 'Otorisasi & beri nomor', 'ikon' => 'ki-verify', 'warna' => 'primary',
            'konfirmasi' => 'Otorisasi SPD ini? Nomor resmi diberikan dan Anda dicatat sebagai penandatangan.'],
        'kunci' => ['label' => 'Kunci', 'ikon' => 'ki-lock', 'warna' => 'dark', 'konfirmasi' => 'Kunci SPD ini?'],
        'batal' => ['label' => 'Batalkan', 'ikon' => 'ki-cross-circle', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Batalkan SPD ini? SPD yang dibatalkan tidak dapat dipulihkan.'],
    ];

    private const PESAN = [
        'ajukan' => 'diajukan ke BUD', 'kembalikan' => 'dikembalikan ke penyusun', 'otorisasi' => 'diotorisasi', 'kunci' => 'dikunci', 'batal' => 'dibatalkan',
    ];

    protected function service(): MasterDataService
    {
        return $this->spd();
    }

    protected function spd(): SpdService
    {
        return app(SpdService::class);
    }

    protected function request(): string
    {
        return SpdRequest::class;
    }

    protected function tampilan(): array
    {
        $k = app(KebijakanSpdService::class)->kebijakan();
        $periode = $k ? collect(KebijakanSpdService::daftarPeriode($k))->pluck('teks', 'urutan')->all() : [];
        $jadwal = $this->spd()->jadwalDpaAktif();

        return [
            'judul' => 'Daftar SPD',
            'breadcrumb' => ['SPD', 'Daftar SPD'],
            'sebelum' => ['view' => 'spd._info', 'data' => ['kebijakan' => $k, 'jadwal' => $jadwal,
                'level' => $k ? KebijakanSpdService::LABEL_LEVEL[KebijakanSpdService::level($k->penerbitanSpd)] : null]],
            'aksi' => ['rincian' => ['label' => 'Buka rincian', 'ikon' => 'ki-eye', 'tautan' => true]] + self::AKSI,
            'kolom' => [
                ['data' => 'nomor_teks', 'judul' => 'Nomor SPD', 'urut' => 'spd.nomor_urut', 'lebar' => '170px'],
                ['data' => 'periode_teks', 'judul' => 'Bulan Terbit · Periode', 'urut' => 'spd.urutan_periode'],
                ['data' => 'unit_teks', 'judul' => 'SKPD', 'urut' => 'unit.kode_unit', 'lebar' => '250px'],
                ['data' => 'jadwal.nama_jadwal', 'judul' => 'Jadwal'],
                ['data' => 'total', 'judul' => 'SPD Periode Ini', 'format' => 'uang'],
                ['data' => 'tanggal_teks', 'judul' => 'Dibuat · Diotorisasi', 'urut' => 'spd.tanggal_dibuat'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'spd.status'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'SKPD', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true,
                    'filter_tetap' => ['skpd' => 1], 'kunci_saat_ubah' => true, 'lebar' => 12],
                ['nama' => 'urutan_periode', 'label' => 'Periode', 'tipe' => 'select', 'opsi' => $periode, 'wajib' => true, 'lebar' => 6],
                ['nama' => 'bulan_terbit', 'label' => 'Bulan terbit', 'tipe' => 'select', 'opsi' => KebijakanSpdService::BULAN, 'wajib' => true,
                    'bawaan' => now()->month, 'lebar' => 6],
            ],
            'filter' => [
                ['nama' => 'periode', 'label' => 'Semua periode', 'tipe' => 'select', 'opsi' => $periode],
                ['nama' => 'bulan', 'label' => 'Semua bulan terbit', 'tipe' => 'select', 'opsi' => KebijakanSpdService::BULAN],
                ['nama' => 'unit', 'label' => 'Semua SKPD', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'filter_tetap' => ['skpd' => 1]],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => SpdService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'nomor_teks' => $model->nomor_spd ?: '— (draft #'.$model->id.')',
            'periode_teks' => KebijakanSpdService::BULAN[$model->bulan_terbit].' · '.KebijakanSpdService::teksPeriode($model),
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'tanggal_teks' => $model->tanggal_dibuat->format('d-m-Y').' · '.($model->tanggal_otorisasi?->format('d-m-Y') ?? '—'),
            'status_teks' => SpdService::STATUS[$model->status] ?? $model->status,
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['rincian' => route('spd.rincian', $model->id)];
        foreach ($this->spd()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('spd.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => $model->status === 'draft', 'delete' => false];
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_unit' => $model->unit->kode_unit.' '.$model->unit->nama_unit];
    }

    // ------------------------------------------------------------------ rincian (F19) & aksi

    public function rincian(int $id): View
    {
        $svc = $this->spd();
        /** @var Spd $m */
        $m = $svc->cari($id);
        $m->load(['approvalLogs.pegawai.pegawaiProfil', 'kebijakanSpd.penerbitanSpd']);
        $tabel = $svc->rincianTabel($m);
        $boleh = $m->status === 'draft' && auth()->user()->can('spd.edit');

        return view('spd.rincian', [
            'm' => $m,
            'judul' => $svc->label($m),
            'status' => SpdService::STATUS[$m->status] ?? $m->status,
            'periode' => KebijakanSpdService::teksPeriode($m),
            'bulan' => KebijakanSpdService::BULAN,
            'tabel' => $tabel,
            'labelLevel' => KebijakanSpdService::LABEL_LEVEL[$tabel['level']],
            'masalah' => in_array($m->status, ['draft', 'diajukan'], true) ? $svc->periksa($m, $tabel) : [],
            'bolehUbah' => $boleh,
            'aksi' => collect($svc->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + ['url' => route('spd.aksi', [$m->id, $a])]])->all(),
            'kembali' => url()->previous() === url()->current() ? route('spd.index') : url()->previous(route('spd.index')),
        ]);
    }

    public function simpanRincian(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['nilai' => 'present|array', 'nilai.*' => 'nullable|numeric|min:0|max:9999999999999999']);
        $this->spd()->simpanRincian($this->spd()->cari($id), $data['nilai']);

        return response()->json(['message' => 'Rincian SPD disimpan.']);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->spd();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->input('alasan'));

        return response()->json(['message' => 'SPD "'.$svc->label($m->load('unit')).'" '.self::PESAN[$aksi].'.']);
    }
}
