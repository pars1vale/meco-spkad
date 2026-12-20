<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\TbpRequest;
use App\Models\Penatausahaan\Tbp;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\RealisasiPendapatanService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Penatausahaan\TbpService;
use App\Services\Spd\KebijakanSpdService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 12g2: P01 Daftar TBP (+ header lewat modal), halaman rincian rekening pendapatan, aksi terbitkan/batal. */
class TbpController extends MasterDataController
{
    protected string $route = 'penatausahaan.tbp';

    /** Tidak ada permission tbp.delete: hapus draft mengikuti tbp.edit. */
    public const IZIN = ['view' => 'tbp.view', 'create' => 'tbp.create', 'edit' => 'tbp.edit', 'delete' => 'tbp.edit'];

    protected string|array $izin = self::IZIN;

    public const AKSI = [
        'terbitkan' => ['label' => 'Terbitkan', 'ikon' => 'ki-verify', 'warna' => 'success',
            'konfirmasi' => 'Terbitkan TBP ini? Nomor resmi diberikan dan TBP siap disetor lewat STS.'],
        'batal' => ['label' => 'Batalkan', 'ikon' => 'ki-cross-circle', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Batalkan TBP ini? TBP yang dibatalkan tidak dapat disetor.'],
    ];

    private const PESAN = ['terbitkan' => 'diterbitkan', 'batal' => 'dibatalkan'];

    protected function service(): MasterDataService
    {
        return $this->tbp();
    }

    protected function tbp(): TbpService
    {
        return app(TbpService::class);
    }

    protected function request(): string
    {
        return TbpRequest::class;
    }

    protected function tampilan(): array
    {
        $tahun = (int) session('tahun_anggaran', now()->year);

        return [
            'judul' => 'TBP (Tanda Bukti Pembayaran)',
            'breadcrumb' => ['Penatausahaan Penerimaan', 'TBP'],
            'sebelum' => ['view' => 'penatausahaan.tbp._info', 'data' => ['jadwal' => app(SisaPaguService::class)->jadwalDpaAktif($tahun)]],
            'aksi' => ['rincian' => ['label' => 'Buka rincian', 'ikon' => 'ki-eye', 'tautan' => true]] + self::AKSI,
            'kolom' => [
                ['data' => 'nomor_teks', 'judul' => 'Nomor TBP', 'urut' => 'tbp.nomor_urut', 'lebar' => '170px'],
                ['data' => 'tanggal_teks', 'judul' => 'Tanggal', 'urut' => 'tbp.tanggal_tbp'],
                ['data' => 'nama_penyetor', 'judul' => 'Penyetor', 'urut' => 'tbp.nama_penyetor'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '220px'],
                ['data' => 'cara_teks', 'judul' => 'Cara', 'urut' => 'tbp.cara_bayar'],
                ['data' => 'total', 'judul' => 'Total', 'urut' => 'tbp.total', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'tbp.status'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'kunci_saat_ubah' => true],
                ['nama' => 'tanggal_tbp', 'label' => 'Tanggal diterima', 'tipe' => 'tanggal', 'wajib' => true, 'bawaan' => now()->toDateString(), 'lebar' => 6],
                ['nama' => 'cara_bayar', 'label' => 'Cara terima', 'tipe' => 'select', 'opsi' => TbpService::CARA, 'wajib' => true, 'bawaan' => 'tunai', 'lebar' => 6],
                ['nama' => 'nama_penyetor', 'label' => 'Nama penyetor / wajib bayar', 'tipe' => 'text', 'wajib' => true],
                ['nama' => 'alamat_penyetor', 'label' => 'Alamat penyetor', 'tipe' => 'textarea'],
                ['nama' => 'uraian', 'label' => 'Uraian penerimaan', 'tipe' => 'textarea', 'wajib' => true, 'bantuan' => 'Mis. retribusi pelayanan … bulan …'],
            ],
            'filter' => [
                ['nama' => 'bulan', 'label' => 'Semua bulan', 'tipe' => 'select', 'opsi' => KebijakanSpdService::BULAN],
                ['nama' => 'cara_bayar', 'label' => 'Semua cara', 'tipe' => 'select', 'opsi' => TbpService::CARA],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => TbpService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        /** @var Tbp $model */
        return array_merge(parent::baris($model), [
            'nomor_teks' => $model->nomor_tbp ?: '— (draft #'.$model->id.')',
            'tanggal_teks' => $model->tanggal_tbp->format('d-m-Y'),
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'cara_teks' => TbpService::CARA[$model->cara_bayar] ?? $model->cara_bayar,
            'status_teks' => TbpService::STATUS[$model->status] ?? $model->status,
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['rincian' => route('penatausahaan.tbp.rincian', $model->id)];
        foreach ($this->tbp()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('penatausahaan.tbp.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => $model->status === 'draft', 'delete' => $model->status === 'draft' && blank($model->nomor_tbp)];
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_unit' => app(UnitService::class)->label($model->unit)];
    }

    // ------------------------------------------------------------------ rincian & aksi

    public function rincian(int $id): View
    {
        $svc = $this->tbp();
        /** @var Tbp $m */
        $m = $svc->cari($id);
        $m->load(['rincian.akun', 'approvalLogs.pegawai.pegawaiProfil']);
        $rekening = app(RealisasiPendapatanService::class)->rekening($m->id_unit, ['tahun' => $m->tahun_anggaran, 'kecuali_tbp' => $m->id]);
        $boleh = $m->status === 'draft' && auth()->user()->can('tbp.edit');

        return view('penatausahaan.tbp.rincian', [
            'm' => $m,
            'status' => TbpService::STATUS[$m->status] ?? $m->status,
            'rincian' => $m->rincian->sortBy('id')->map(fn ($r) => [
                'id_akun' => $r->id_akun, 'kode_akun' => $r->akun->kode_akun, 'nama_akun' => $r->akun->nama_akun, 'uraian' => $r->uraian, 'nilai' => (string) $r->nilai,
                'anggaran' => $rekening[$r->id_akun]['anggaran'] ?? null, 'tbp' => $rekening[$r->id_akun]['tbp'] ?? null,
            ])->values(),
            'rekening' => $boleh ? $rekening->values() : collect(),
            'sts' => $m->stsRincian()->with('sts')->get()->pluck('sts')->unique('id')->values(),
            'masalah' => $m->status === 'draft' ? $svc->periksa($m) : [],
            'bolehUbah' => $boleh,
            'aksi' => collect($svc->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + ['url' => route('penatausahaan.tbp.aksi', [$m->id, $a])]])->all(),
            'kembali' => url()->previous() === url()->current() ? route('penatausahaan.tbp.index') : url()->previous(route('penatausahaan.tbp.index')),
        ]);
    }

    public function simpanRincian(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'baris' => 'present|array|max:500',
            'baris.*.id_akun' => 'required|integer',
            'baris.*.uraian' => 'nullable|string|max:1000',
            'baris.*.nilai' => 'required|numeric|gt:0|max:9999999999999999',
        ], [], ['baris.*.nilai' => 'nilai', 'baris.*.id_akun' => 'rekening']);
        $this->tbp()->simpanRincian($this->tbp()->cari($id), $data['baris']);

        return response()->json(['message' => 'Rincian TBP disimpan.']);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->tbp();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->input('alasan'));

        return response()->json(['message' => 'TBP "'.$svc->label($m).'" '.self::PESAN[$aksi].'.']);
    }
}
