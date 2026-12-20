<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\SpmRequest;
use App\Models\Penatausahaan\Spm;
use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Penatausahaan\SpmService;
use App\Services\Penatausahaan\SppService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 12c: F05 Daftar SPM + antrian SPP siap SPM, F06 halaman rincian SPM, aksi alur per baris. */
class SpmController extends MasterDataController
{
    protected string $route = 'penatausahaan.spm';

    protected string|array $izin = 'spm';

    public const AKSI = [
        'kirim-bud' => ['label' => 'Tanda tangani & kirim ke BUD', 'ikon' => 'ki-send', 'warna' => 'success',
            'konfirmasi' => 'Anda menyatakan SPM ini benar dan menandatanganinya sebagai PA/KPA. Kirim ke BUD?'],
        'kembalikan' => ['label' => 'Kembalikan ke PPK-SKPD', 'ikon' => 'ki-arrow-circle-left', 'warna' => 'warning', 'alasan' => true,
            'konfirmasi' => 'Kembalikan SPM ini ke PPK-SKPD untuk diperbaiki?'],
        'terima' => ['label' => 'Terima (BUD)', 'ikon' => 'ki-check-circle', 'warna' => 'success',
            'konfirmasi' => 'Terima SPM ini? SPM masuk antrian siap diterbitkan SP2D.'],
        'tolak' => ['label' => 'Tolak (BUD)', 'ikon' => 'ki-cross-square', 'warna' => 'warning', 'alasan' => true,
            'konfirmasi' => 'Tolak SPM ini? PA/KPA atau PPK-SKPD lalu membatalkannya dan SPP-nya dapat dibuatkan SPM baru.'],
        'batal' => ['label' => 'Batalkan', 'ikon' => 'ki-cross-circle', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Batalkan SPM ini? SPP-nya kembali ke antrian siap SPM (atau dapat dibatalkan bendahara).'],
    ];

    private const PESAN = ['kirim-bud' => 'dikirim ke BUD', 'kembalikan' => 'dikembalikan ke PPK-SKPD', 'terima' => 'diterima BUD',
        'tolak' => 'ditolak BUD', 'batal' => 'dibatalkan'];

    protected function service(): MasterDataService
    {
        return $this->spm();
    }

    protected function spm(): SpmService
    {
        return app(SpmService::class);
    }

    protected function request(): string
    {
        return SpmRequest::class;
    }

    protected function tampilan(): array
    {
        $buat = auth()->user()->can('spm.create');

        return [
            'judul' => 'SPM',
            'breadcrumb' => ['Penatausahaan Pengeluaran', 'SPM'],
            'sebelum' => ['view' => 'penatausahaan.spm._antrian', 'data' => [
                'antrian' => $buat ? $this->spm()->antrian()->with(['unit', 'pihakKetiga'])->withSum('potongan as total_potongan', 'nilai')->limit(100)->get() : null,
            ]],
            'aksi' => ['rincian' => ['label' => 'Buka rincian', 'ikon' => 'ki-eye', 'tautan' => true]] + self::AKSI,
            'kolom' => [
                ['data' => 'nomor_teks', 'judul' => 'Nomor SPM', 'urut' => 'spm.nomor_urut', 'lebar' => '170px'],
                ['data' => 'tanggal_teks', 'judul' => 'Tanggal', 'urut' => 'spm.tanggal_spm'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'spm.jenis'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '200px'],
                ['data' => 'spp_teks', 'judul' => 'SPP · Uraian', 'urut' => 'spp.nomor_urut', 'lebar' => '260px'],
                ['data' => 'nilai_spm', 'judul' => 'Nilai SPM', 'urut' => 'spm.nilai_spm', 'format' => 'uang'],
                ['data' => 'nilai_potongan', 'judul' => 'Potongan', 'format' => 'uang'],
                ['data' => 'nilai_bersih', 'judul' => 'Bersih', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'spm.status'],
            ],
            'form' => [
                ['nama' => 'id_spp', 'label' => 'SPP', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.spm.opsi-spp', 'wajib' => true, 'kunci_saat_ubah' => true,
                    'bantuan' => 'SPP yang sudah disetujui PPK-SKPD dan belum dibuatkan SPM. Nilai & potongan SPM disalin dari SPP.'],
                ['nama' => 'tanggal_spm', 'label' => 'Tanggal SPM', 'tipe' => 'tanggal', 'wajib' => true, 'bawaan' => now()->toDateString(), 'lebar' => 6],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => SppService::JENIS],
                ['nama' => 'bulan', 'label' => 'Semua bulan', 'tipe' => 'select', 'opsi' => \App\Services\Spd\KebijakanSpdService::BULAN],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => SpmService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        /** @var Spm $model */
        return array_merge(parent::baris($model), [
            'nomor_teks' => $model->nomor_spm ?: '— (draft #'.$model->id.')',
            'tanggal_teks' => $model->tanggal_spm->format('d-m-Y'),
            'jenis_teks' => SppService::JENIS[$model->jenis] ?? $model->jenis,
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'spp_teks' => $model->spp->nomor_spp.' · '.$model->spp->uraian.($model->spp->pihakKetiga ? ' · '.$model->spp->pihakKetiga->nama : ''),
            'status_teks' => (SpmService::STATUS[$model->status] ?? $model->status).($model->status === 'draft' && $model->alasan_tolak ? ' (dikembalikan)' : ''),
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['rincian' => route('penatausahaan.spm.rincian', $model->id)];
        foreach ($this->spm()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('penatausahaan.spm.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => $model->status === 'draft', 'delete' => $model->status === 'draft' && blank($model->nomor_spm)];
    }

    protected function teksPilihan(Model $model): array
    {
        /** @var Spm $model */
        return ['id_spp' => $this->spm()->labelSpp($model->spp)];
    }

    // ------------------------------------------------------------------ rincian (F06) & aksi

    public function rincian(int $id): View
    {
        $svc = $this->spm();
        /** @var Spm $m */
        $m = $svc->cari($id);
        $m->load(['sp2d', 'spp.rincian', 'spp.potongan.akunPotongan', 'spp.spd', 'spp.kontrak', 'spp.rekeningSkpd.bank', 'spp.pihakKetiga.bank',
            'approvalLogs.pegawai.pegawaiProfil']);
        $posisi = app(SisaPaguService::class)->rincian($m->id_unit, ['tahun' => $m->tahun_anggaran]);

        return view('penatausahaan.spm.rincian', [
            'm' => $m,
            'spp' => $m->spp,
            'status' => SpmService::STATUS[$m->status] ?? $m->status,
            'jenis' => SppService::JENIS[$m->jenis] ?? $m->jenis,
            'rincian' => $m->spp->rincian->map(fn ($r) => ['nilai' => (string) $r->nilai, 'uraian' => $r->uraian]
                + ($posisi->get($r->id_dpa_rincian) ?? ['kode_sub_kegiatan' => '?', 'nama_sub_kegiatan' => 'Rincian tidak ada di DPA aktif',
                    'kode_akun' => '', 'nama_akun' => ''])),
            'jenisPajak' => SppService::JENIS_PAJAK,
            'masalah' => in_array($m->status, ['draft', 'diajukan_ke_bud'], true) ? $svc->periksa($m) : [],
            'bolehUbah' => $m->status === 'draft' && auth()->user()->can('spm.edit'),
            'aksi' => collect($svc->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + ['url' => route('penatausahaan.spm.aksi', [$m->id, $a])]])->all(),
            'kembali' => url()->previous() === url()->current() ? route('penatausahaan.spm.index') : url()->previous(route('penatausahaan.spm.index')),
        ]);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->spm();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->input('alasan'));

        return response()->json(['message' => 'SPM "'.$svc->label($m).'" '.self::PESAN[$aksi].'.']);
    }

    /** Pilihan SPP siap SPM: ?q= */
    public function opsiSpp(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->spm()->opsiSpp((string) $request->input('q', ''))->values()]);
    }
}
