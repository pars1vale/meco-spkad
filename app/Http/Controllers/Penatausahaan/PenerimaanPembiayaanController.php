<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\PenerimaanPembiayaanRequest;
use App\Models\Penatausahaan\PenerimaanPembiayaan;
use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\PenerimaanPembiayaanService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Spd\KebijakanSpdService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 12h2: PB01 Penerimaan Pembiayaan — daftar + form (modal), aksi ajukan / sahkan / tolak / batal per baris. */
class PenerimaanPembiayaanController extends MasterDataController
{
    protected string $route = 'penatausahaan.penerimaan-pembiayaan';

    /** Hapus draft mengikuti .edit. */
    public const IZIN = ['view' => 'penerimaan-pembiayaan.view', 'create' => 'penerimaan-pembiayaan.create',
        'edit' => 'penerimaan-pembiayaan.edit', 'delete' => 'penerimaan-pembiayaan.edit'];

    protected string|array $izin = self::IZIN;

    public const AKSI = [
        'ajukan' => ['label' => 'Ajukan', 'ikon' => 'ki-send', 'warna' => 'primary',
            'konfirmasi' => 'Ajukan penerimaan pembiayaan ini ke BUD? Nomor resmi diberikan.'],
        'sahkan' => ['label' => 'Sahkan', 'ikon' => 'ki-verify', 'warna' => 'success',
            'konfirmasi' => 'Sahkan penerimaan pembiayaan ini? Nilainya dicatat sebagai realisasi penerimaan pembiayaan.'],
        'tolak' => ['label' => 'Tolak', 'ikon' => 'ki-arrow-circle-left', 'warna' => 'warning', 'alasan' => true,
            'konfirmasi' => 'Kembalikan ke Kuasa BUD untuk diperbaiki?'],
        'batal' => ['label' => 'Batalkan', 'ikon' => 'ki-cross-circle', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Batalkan penerimaan pembiayaan ini? Bila sudah disahkan, realisasinya ikut dibatalkan.'],
    ];

    private const PESAN = ['ajukan' => 'diajukan', 'sahkan' => 'disahkan', 'tolak' => 'dikembalikan', 'batal' => 'dibatalkan'];

    protected function service(): MasterDataService
    {
        return $this->svc();
    }

    private function svc(): PenerimaanPembiayaanService
    {
        return app(PenerimaanPembiayaanService::class);
    }

    protected function request(): string
    {
        return PenerimaanPembiayaanRequest::class;
    }

    protected function tampilan(): array
    {
        $svc = $this->svc();
        $tahun = (int) session('tahun_anggaran', now()->year);

        return [
            'judul' => 'Penerimaan Pembiayaan',
            'breadcrumb' => ['Penatausahaan Pembiayaan', 'Penerimaan Pembiayaan'],
            'sebelum' => ['view' => 'penatausahaan.penerimaan-pembiayaan._info', 'data' => ['jadwal' => app(SisaPaguService::class)->jadwalDpaAktif($tahun)]],
            'aksi' => self::AKSI,
            'kolom' => [
                ['data' => 'nomor_teks', 'judul' => 'Nomor', 'urut' => 'penerimaan_pembiayaan.nomor_urut', 'lebar' => '170px'],
                ['data' => 'tanggal_teks', 'judul' => 'Tanggal', 'urut' => 'penerimaan_pembiayaan.tanggal'],
                ['data' => 'rekening_teks', 'judul' => 'Rekening', 'urut' => 'akun.kode_akun', 'lebar' => '260px'],
                ['data' => 'uraian', 'judul' => 'Uraian'],
                ['data' => 'dasar_teks', 'judul' => 'Dokumen dasar'],
                ['data' => 'nilai', 'judul' => 'Nilai', 'urut' => 'penerimaan_pembiayaan.nilai', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'penerimaan_pembiayaan.status'],
            ],
            'form' => [
                ['nama' => 'id_dpa_rincian', 'label' => 'Rekening penerimaan pembiayaan (DPA)', 'tipe' => 'select', 'opsi' => $svc->opsiRekening()->all(), 'wajib' => true],
                ['nama' => 'tanggal', 'label' => 'Tanggal dana masuk RKUD', 'tipe' => 'tanggal', 'wajib' => true, 'bawaan' => now()->toDateString(), 'lebar' => 6],
                ['nama' => 'nilai', 'label' => 'Nilai', 'tipe' => 'uang', 'wajib' => true, 'lebar' => 6],
                ['nama' => 'id_rkud', 'label' => 'RKUD penerima', 'tipe' => 'select', 'opsi' => $svc->opsiRkud()->all(), 'wajib' => true, 'lebar' => 6],
                ['nama' => 'no_ref_bank', 'label' => 'No. referensi bank / nota kredit', 'tipe' => 'text', 'lebar' => 6, 'bantuan' => 'Wajib sebelum diajukan.'],
                ['nama' => 'uraian', 'label' => 'Uraian', 'tipe' => 'textarea', 'wajib' => true, 'bantuan' => 'Mis. SiLPA TA 2025 sesuai LHP BPK; pencairan pinjaman tahap I.'],
                ['nama' => 'dasar_jenis', 'label' => 'Jenis dokumen dasar', 'tipe' => 'select', 'opsi' => array_combine(PenerimaanPembiayaanService::DASAR, PenerimaanPembiayaanService::DASAR), 'wajib' => true, 'lebar' => 4],
                ['nama' => 'dasar_nomor', 'label' => 'Nomor dokumen dasar', 'tipe' => 'text', 'wajib' => true, 'lebar' => 4],
                ['nama' => 'dasar_tanggal', 'label' => 'Tanggal dokumen dasar', 'tipe' => 'tanggal', 'wajib' => true, 'lebar' => 4],
            ],
            'filter' => [
                ['nama' => 'bulan', 'label' => 'Semua bulan', 'tipe' => 'select', 'opsi' => KebijakanSpdService::BULAN],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => PenerimaanPembiayaanService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        /** @var PenerimaanPembiayaan $model */
        return array_merge(parent::baris($model), [
            'nomor_teks' => $model->nomor ?: '— (draft #'.$model->id.')',
            'tanggal_teks' => $model->tanggal->format('d-m-Y'),
            'rekening_teks' => $model->akun->kode_akun.' '.$model->akun->nama_akun,
            'dasar_teks' => trim($model->dasar_jenis.' '.$model->dasar_nomor.($model->dasar_tanggal ? ' tgl '.$model->dasar_tanggal->format('d-m-Y') : '')),
            'status_teks' => (PenerimaanPembiayaanService::STATUS[$model->status] ?? $model->status).($model->alasan && in_array($model->status, ['ditolak', 'dibatalkan'], true) ? ' – '.$model->alasan : ''),
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = [];
        foreach ($this->svc()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('penatausahaan.penerimaan-pembiayaan.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        $edit = in_array($model->status, ['draft', 'ditolak'], true);

        return ['edit' => $edit, 'delete' => $model->status === 'draft' && blank($model->nomor)];
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->svc();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->input('alasan'));

        return response()->json(['message' => 'Penerimaan pembiayaan "'.$svc->label($m).'" '.self::PESAN[$aksi].'.']);
    }
}
