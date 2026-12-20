<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\Sp2dRequest;
use App\Models\Penatausahaan\Sp2d;
use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Penatausahaan\Sp2dService;
use App\Services\Penatausahaan\SppService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 12d: F07 antrian SPM & Daftar SP2D, F08 penerbitan (modal), F08b pencairan, F08c pembatalan, halaman rincian SP2D. */
class Sp2dController extends MasterDataController
{
    protected string $route = 'penatausahaan.sp2d';

    /** SP2D tidak pernah diubah/dihapus (hanya_tambah); edit/delete dipetakan ke izin terbitkan agar route tetap terjaga. */
    public const IZIN = ['view' => 'sp2d.view', 'create' => 'sp2d.terbitkan', 'edit' => 'sp2d.terbitkan', 'delete' => 'sp2d.terbitkan'];

    protected string|array $izin = self::IZIN;

    public const AKSI = [
        'cairkan' => ['label' => 'Cairkan', 'ikon' => 'ki-dollar', 'warna' => 'success',
            'konfirmasi' => 'Catat pencairan SP2D ini sesuai bukti bank?',
            'isian' => [['nama' => 'tanggal_cair', 'label' => 'Tanggal cair', 'tipe' => 'date'], ['nama' => 'no_ref_bank', 'label' => 'No. referensi bank', 'tipe' => 'text']]],
        'batal' => ['label' => 'Batalkan', 'ikon' => 'ki-cross-circle', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Batalkan SP2D ini? Nilainya kembali ke sisa pagu dan SPM-nya kembali ke antrian siap SP2D.'],
    ];

    private const PESAN = ['cairkan' => 'dicatat cair', 'batal' => 'dibatalkan'];

    protected function service(): MasterDataService
    {
        return $this->sp2d();
    }

    protected function sp2d(): Sp2dService
    {
        return app(Sp2dService::class);
    }

    protected function request(): string
    {
        return Sp2dRequest::class;
    }

    protected function tampilan(): array
    {
        $user = auth()->user();
        $svc = $this->sp2d();
        $rkud = $svc->opsiRkud();

        return [
            'judul' => 'SP2D',
            'breadcrumb' => ['Penatausahaan Pengeluaran', 'SP2D'],
            'hanya_tambah' => true,
            'sebelum' => ['view' => 'penatausahaan.sp2d._antrian', 'data' => [
                'menunggu' => $user->can('spm.terima-bud') ? $svc->menungguBud()->with(['unit', 'spp.pihakKetiga'])->limit(100)->get() : null,
                'antrian' => $user->can('sp2d.terbitkan') ? $svc->antrian()->with(['unit', 'spp.pihakKetiga', 'spp.rekeningSkpd'])->limit(100)->get() : null,
                'rkud' => $rkud,
            ]],
            'aksi' => ['rincian' => ['label' => 'Buka rincian', 'ikon' => 'ki-eye', 'tautan' => true]]
                + array_replace_recursive(self::AKSI, ['cairkan' => ['isian' => [['bawaan' => now()->toDateString()]]]]),
            'kolom' => [
                ['data' => 'nomor_teks', 'judul' => 'Nomor SP2D', 'urut' => 'sp2d.nomor_urut', 'lebar' => '170px'],
                ['data' => 'tanggal_teks', 'judul' => 'Tanggal', 'urut' => 'sp2d.tanggal_sp2d'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'spm.jenis'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '200px'],
                ['data' => 'spm_teks', 'judul' => 'SPM · Uraian', 'urut' => 'spm.nomor_urut', 'lebar' => '240px'],
                ['data' => 'tujuan_teks', 'judul' => 'Dibayar ke', 'lebar' => '200px'],
                ['data' => 'nilai_brutto', 'judul' => 'Bruto', 'urut' => 'sp2d.nilai_brutto', 'format' => 'uang'],
                ['data' => 'nilai_potongan', 'judul' => 'Potongan', 'format' => 'uang'],
                ['data' => 'nilai_netto', 'judul' => 'Netto', 'urut' => 'sp2d.nilai_netto', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'sp2d.status'],
            ],
            'form' => [
                ['nama' => 'id_spm', 'label' => 'SPM', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.sp2d.opsi-spm', 'wajib' => true,
                    'bantuan' => 'SPM yang sudah diterima BUD dan belum diterbitkan SP2D. Nilai & tujuan bayar disalin dari SPM/SPP.'],
                ['nama' => 'tanggal_sp2d', 'label' => 'Tanggal SP2D', 'tipe' => 'tanggal', 'wajib' => true, 'bawaan' => now()->toDateString(), 'lebar' => 6],
                ['nama' => 'id_rkud', 'label' => 'RKUD (sumber dana)', 'tipe' => 'select', 'opsi' => $rkud->all(), 'wajib' => true, 'lebar' => 6],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => SppService::JENIS],
                ['nama' => 'bulan', 'label' => 'Semua bulan', 'tipe' => 'select', 'opsi' => \App\Services\Spd\KebijakanSpdService::BULAN],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'rkud', 'label' => 'Semua RKUD', 'tipe' => 'select', 'opsi' => $rkud->all()],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => Sp2dService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        /** @var Sp2d $model */
        $spm = $model->spm;

        return array_merge(parent::baris($model), [
            'nomor_teks' => $model->nomor_sp2d ?: '#'.$model->id,
            'tanggal_teks' => $model->tanggal_sp2d->format('d-m-Y'),
            'jenis_teks' => SppService::JENIS[$spm->jenis] ?? $spm->jenis,
            'unit_teks' => $spm->unit->kode_unit.' '.$spm->unit->nama_unit,
            'spm_teks' => $spm->nomor_spm.' · '.$spm->spp->uraian,
            'tujuan_teks' => $this->tujuan($model),
            'status_teks' => (Sp2dService::STATUS[$model->status] ?? $model->status)
                .($model->status === 'dicairkan' ? ' '.$model->tanggal_cair->format('d-m-Y') : ''),
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['rincian' => route('penatausahaan.sp2d.rincian', $model->id)];
        foreach ($this->sp2d()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('penatausahaan.sp2d.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => false, 'delete' => false];
    }

    private function tujuan(Sp2d $m): string
    {
        if ($m->pihakKetiga) {
            return $m->pihakKetiga->nama;
        }

        return $m->rekeningSkpd ? $m->rekeningSkpd->bank->nama_bank.' '.$m->rekeningSkpd->no_rekening.' a.n. '.$m->rekeningSkpd->nama_rekening : '—';
    }

    // ------------------------------------------------------------------ rincian & aksi

    public function rincian(int $id): View
    {
        $svc = $this->sp2d();
        /** @var Sp2d $m */
        $m = $svc->cari($id);
        $m->load(['spm.spp.rincian', 'spm.spp.potongan.akunPotongan', 'spm.spp.spd', 'spm.spp.kontrak', 'pihakKetiga.bank', 'rekeningSkpd.bank',
            'rkud.bank', 'unitBud', 'penandatangan', 'approvalLogs.pegawai.pegawaiProfil']);
        $spp = $m->spm->spp;
        $posisi = app(SisaPaguService::class)->rincian($m->spm->id_unit, ['tahun' => $m->tahun_anggaran]);

        return view('penatausahaan.sp2d.rincian', [
            'm' => $m,
            'spm' => $m->spm,
            'spp' => $spp,
            'status' => Sp2dService::STATUS[$m->status] ?? $m->status,
            'jenis' => SppService::JENIS[$m->spm->jenis] ?? $m->spm->jenis,
            'rincian' => $spp->rincian->map(fn ($r) => ['nilai' => (string) $r->nilai, 'uraian' => $r->uraian]
                + ($posisi->get($r->id_dpa_rincian) ?? ['kode_sub_kegiatan' => '?', 'nama_sub_kegiatan' => 'Rincian tidak ada di DPA aktif',
                    'kode_akun' => '', 'nama_akun' => ''])),
            'jenisPajak' => SppService::JENIS_PAJAK,
            'aksi' => collect($svc->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + ['url' => route('penatausahaan.sp2d.aksi', [$m->id, $a])]])->all(),
            'kembali' => url()->previous() === url()->current() ? route('penatausahaan.sp2d.index') : url()->previous(route('penatausahaan.sp2d.index')),
        ]);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->sp2d();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->only(['alasan', 'tanggal_cair', 'no_ref_bank']));

        return response()->json(['message' => 'SP2D "'.$svc->label($m).'" '.self::PESAN[$aksi].'.']);
    }

    /** Pilihan SPM siap SP2D: ?q= */
    public function opsiSpm(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->sp2d()->opsiSpm((string) $request->input('q', ''))->values()]);
    }
}
