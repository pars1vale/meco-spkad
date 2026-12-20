<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\SppRequest;
use App\Models\Penatausahaan\Spp;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\PihakKetigaService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Penatausahaan\PenerimaanPembiayaanService;
use App\Services\Penatausahaan\SppService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Langkah 12b: F01 Daftar SPP (+ header lewat modal), F02 halaman rincian & potongan, aksi alur per baris. */
class SppController extends MasterDataController
{
    protected string $route = 'penatausahaan.spp';

    protected string|array $izin = 'spp';

    public const AKSI = [
        'ajukan' => ['label' => 'Ajukan ke PPK-SKPD', 'ikon' => 'ki-send', 'warna' => 'success', 'konfirmasi' => 'Ajukan SPP ini untuk diverifikasi PPK-SKPD?'],
        'verifikasi' => ['label' => 'Verifikasi', 'ikon' => 'ki-check-square', 'warna' => 'info', 'konfirmasi' => 'Nyatakan SPP ini lengkap & benar (verifikasi)?'],
        'setujui' => ['label' => 'Setujui', 'ikon' => 'ki-verify', 'warna' => 'primary', 'konfirmasi' => 'Setujui SPP ini? SPP yang disetujui siap dibuatkan SPM.'],
        'tolak' => ['label' => 'Tolak', 'ikon' => 'ki-arrow-circle-left', 'warna' => 'warning', 'alasan' => true,
            'konfirmasi' => 'Tolak SPP ini? Bendahara memperbaiki lalu mengajukan ulang.'],
        'batal' => ['label' => 'Batalkan', 'ikon' => 'ki-cross-circle', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Batalkan SPP ini? SPP yang dibatalkan tidak dapat dipulihkan dan nilainya kembali ke sisa pagu.'],
    ];

    private const PESAN = ['ajukan' => 'diajukan', 'verifikasi' => 'diverifikasi', 'setujui' => 'disetujui', 'tolak' => 'ditolak', 'batal' => 'dibatalkan'];

    protected function service(): MasterDataService
    {
        return $this->spp();
    }

    protected function spp(): SppService
    {
        return app(SppService::class);
    }

    protected function request(): string
    {
        return SppRequest::class;
    }

    protected function tampilan(): array
    {
        $ls = ['LS_GAJI', 'LS_BARJAS', 'LS_LAINNYA', SppService::PEMBIAYAAN];
        $dasar = array_combine(PenerimaanPembiayaanService::DASAR, PenerimaanPembiayaanService::DASAR);
        $tahun = (int) session('tahun_anggaran', now()->year);

        return [
            'judul' => 'SPP',
            'breadcrumb' => ['Penatausahaan Pengeluaran', 'SPP'],
            'ukuran_modal' => 'mw-850px',
            'sebelum' => ['view' => 'penatausahaan.spp._info', 'data' => ['jadwal' => app(SisaPaguService::class)->jadwalDpaAktif($tahun)]],
            'aksi' => ['rincian' => ['label' => 'Buka rincian', 'ikon' => 'ki-eye', 'tautan' => true]] + self::AKSI,
            'kolom' => [
                ['data' => 'nomor_teks', 'judul' => 'Nomor SPP', 'urut' => 'spp.nomor_urut', 'lebar' => '170px'],
                ['data' => 'tanggal_teks', 'judul' => 'Tanggal', 'urut' => 'spp.tanggal_spp'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'spp.jenis'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '200px'],
                ['data' => 'uraian_teks', 'judul' => 'Uraian · Penerima', 'lebar' => '260px'],
                ['data' => 'nilai_spp', 'judul' => 'Nilai SPP', 'urut' => 'spp.nilai_spp', 'format' => 'uang'],
                ['data' => 'total_potongan', 'judul' => 'Potongan', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'spp.status'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true,
                    'kunci_saat_ubah' => true, 'lebar' => 8],
                ['nama' => 'jenis', 'label' => 'Jenis SPP', 'tipe' => 'select', 'opsi' => SppService::JENIS, 'wajib' => true, 'kunci_saat_ubah' => true, 'lebar' => 4],
                ['nama' => 'tanggal_spp', 'label' => 'Tanggal SPP', 'tipe' => 'tanggal', 'wajib' => true, 'bawaan' => now()->toDateString(), 'lebar' => 4],
                ['nama' => 'id_spd', 'label' => 'SPD acuan', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.spp.opsi-spd', 'param' => ['unit' => 'id_unit'],
                    'wajib' => true, 'lebar' => 8, 'bantuan' => 'SPD SKPD yang sudah diotorisasi BUD.'],
                ['nama' => 'nilai_spp', 'label' => 'Nilai SPP UP', 'tipe' => 'uang', 'tampil_bila' => ['jenis' => ['UP']], 'lebar' => 6,
                    'bantuan' => 'Σ SPP UP setahun tidak melebihi besaran UP unit.'],
                ['nama' => 'id_spj', 'label' => 'SPJ acuan (GU)', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.spp.opsi-spj', 'param' => ['unit' => 'id_unit'],
                    'tampil_bila' => ['jenis' => ['GU']], 'bantuan' => 'SPJ UP/GU yang sudah disahkan PPK-SKPD; nilai & rincian SPP GU mengikuti SPJ.'],
                ['nama' => 'id_kontrak', 'label' => 'Kontrak', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.kontrak.opsi', 'param' => ['unit' => 'id_unit'],
                    'filter_tetap' => ['status' => 'aktif'], 'tampil_bila' => ['jenis' => ['LS_BARJAS']], 'lebar' => 6,
                    'bantuan' => 'Opsional; bila diisi, pihak ketiga mengikuti kontrak.'],
                ['nama' => 'id_pihak_ketiga', 'label' => 'Pihak ketiga (penerima)', 'tipe' => 'select-ajax', 'sumber' => 'penatausahaan.pihak-ketiga.opsi',
                    'filter_tetap' => ['status' => 1], 'tampil_bila' => ['jenis' => $ls], 'lebar' => 6],
                ['nama' => 'dasar_jenis', 'label' => 'Jenis dokumen dasar', 'tipe' => 'select', 'opsi' => $dasar, 'tampil_bila' => ['jenis' => [SppService::PEMBIAYAAN]], 'lebar' => 4,
                    'bantuan' => 'Wajib untuk LS Pembiayaan.'],
                ['nama' => 'dasar_nomor', 'label' => 'Nomor dokumen dasar', 'tipe' => 'text', 'tampil_bila' => ['jenis' => [SppService::PEMBIAYAAN]], 'lebar' => 4],
                ['nama' => 'dasar_tanggal', 'label' => 'Tanggal dokumen dasar', 'tipe' => 'tanggal', 'tampil_bila' => ['jenis' => [SppService::PEMBIAYAAN]], 'lebar' => 4],
                ['nama' => 'uraian', 'label' => 'Uraian / keperluan', 'tipe' => 'textarea', 'wajib' => true],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => SppService::JENIS],
                ['nama' => 'bulan', 'label' => 'Semua bulan', 'tipe' => 'select', 'opsi' => \App\Services\Spd\KebijakanSpdService::BULAN],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => ['menunggu' => 'Menunggu verifikasi'] + SppService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'nomor_teks' => $model->nomor_spp ?: '— (draft #'.$model->id.')',
            'tanggal_teks' => $model->tanggal_spp->format('d-m-Y'),
            'jenis_teks' => SppService::JENIS[$model->jenis] ?? $model->jenis,
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'uraian_teks' => $model->uraian.($model->pihakKetiga ? ' · '.$model->pihakKetiga->nama : ''),
            'total_potongan' => $model->total_potongan ?? '0',
            'status_teks' => SppService::STATUS[$model->status] ?? $model->status,
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['rincian' => route('penatausahaan.spp.rincian', $model->id)];
        foreach ($this->spp()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('penatausahaan.spp.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        $edit = in_array($model->status, ['draft', 'ditolak'], true);

        return ['edit' => $edit, 'delete' => $model->status === 'draft' && blank($model->nomor_spp)];
    }

    protected function teksPilihan(Model $model): array
    {
        /** @var Spp $model */
        $model->load(['spd', 'spj', 'kontrak']);

        return [
            'id_unit' => app(UnitService::class)->label($model->unit),
            'id_spd' => $model->spd ? $model->spd->nomor_spd.' ('.$model->spd->tanggal_otorisasi?->format('d-m-Y').')' : null,
            'id_spj' => $model->spj ? ($model->spj->nomor_spj ?: 'SPJ #'.$model->spj->id) : null,
            'id_kontrak' => $model->kontrak ? $model->kontrak->nomor_kontrak : null,
            'id_pihak_ketiga' => $model->pihakKetiga ? app(PihakKetigaService::class)->label($model->pihakKetiga) : null,
        ];
    }

    // ------------------------------------------------------------------ rincian (F02), potongan & aksi

    public function rincian(int $id): View
    {
        $svc = $this->spp();
        /** @var Spp $m */
        $m = $svc->cari($id);
        $m->load(['rincian', 'potongan', 'spd', 'spj', 'kontrak', 'rekeningSkpd.bank', 'spmAktif', 'approvalLogs.pegawai.pegawaiProfil']);
        $pembiayaan = $m->jenis === SppService::PEMBIAYAAN;
        $posisi = $pembiayaan ? $svc->rekeningPembiayaan($m->id_unit, $m->tahun_anggaran, $m->id)
            : app(SisaPaguService::class)->rincian($m->id_unit, ['tahun' => $m->tahun_anggaran, 'kecuali_spp' => $m->id]);
        $boleh = in_array($m->status, ['draft', 'ditolak'], true) && auth()->user()->can('spp.edit');

        return view('penatausahaan.spp.rincian', [
            'm' => $m,
            'judul' => $svc->label($m),
            'status' => SppService::STATUS[$m->status] ?? $m->status,
            'jenis' => SppService::JENIS[$m->jenis],
            'rincian' => $m->rincian->map(fn ($r) => ['id_dpa_rincian' => $r->id_dpa_rincian, 'nilai' => (string) $r->nilai, 'uraian' => $r->uraian]
                + ($posisi->get($r->id_dpa_rincian) ?? ['kode_sub_kegiatan' => '?', 'nama_sub_kegiatan' => 'Rincian tidak ada di DPA aktif',
                    'kode_akun' => '', 'nama_akun' => '', 'tersedia' => '0.00', 'sisa' => '0.00']))->values(),
            'potongan' => $m->potongan->map(fn ($p) => $p->only(['jenis_pajak', 'id_akun_potongan', 'uraian', 'nilai', 'kode_billing']))->values(),
            'akunPotongan' => SppService::ls($m->jenis) ? $svc->akunPotongan($m->tahun_anggaran) : collect(),
            'jenisPajak' => SppService::JENIS_PAJAK,
            'masalah' => in_array($m->status, ['draft', 'ditolak', 'diajukan', 'diverifikasi_ppk'], true) ? $svc->periksa($m) : [],
            'bolehUbah' => $boleh,
            'rincianDpa' => in_array($m->jenis, SppService::RINCIAN_DPA, true) || $pembiayaan,
            'pembiayaan' => $pembiayaan,
            'opsiPembiayaan' => $pembiayaan && $boleh ? $posisi->values() : collect(),
            'aksi' => collect($svc->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + ['url' => route('penatausahaan.spp.aksi', [$m->id, $a])]])->all(),
            'kembali' => url()->previous() === url()->current() ? route('penatausahaan.spp.index') : url()->previous(route('penatausahaan.spp.index')),
        ]);
    }

    public function simpanRincian(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'baris' => 'present|array|max:500',
            'baris.*.id_dpa_rincian' => 'required|integer',
            'baris.*.nilai' => 'required|numeric|gt:0|max:9999999999999999',
            'baris.*.uraian' => 'nullable|string|max:1000',
        ], [], ['baris.*.nilai' => 'nilai rincian']);
        $this->spp()->simpanRincian($this->spp()->cari($id), $data['baris']);

        return response()->json(['message' => 'Rincian SPP disimpan.']);
    }

    public function simpanPotongan(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'baris' => 'present|array|max:50',
            'baris.*.jenis_pajak' => ['required', Rule::in(array_keys(SppService::JENIS_PAJAK))],
            'baris.*.id_akun_potongan' => 'required|integer',
            'baris.*.uraian' => 'nullable|string|max:500',
            'baris.*.nilai' => 'required|numeric|gt:0|max:9999999999999999',
            'baris.*.kode_billing' => 'nullable|string|max:30',
        ], [], ['baris.*.nilai' => 'nilai potongan', 'baris.*.id_akun_potongan' => 'akun potongan']);
        $this->spp()->simpanPotongan($this->spp()->cari($id), $data['baris']);

        return response()->json(['message' => 'Potongan pajak disimpan.']);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->spp();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->input('alasan'));

        return response()->json(['message' => 'SPP "'.$svc->label($m).'" '.self::PESAN[$aksi].'.']);
    }

    /** Pilihan SPD acuan: ?filter[unit]= */
    public function opsiSpd(Request $request): JsonResponse
    {
        $unit = (int) data_get($request->input('filter', []), 'unit', 0);

        return response()->json(['results' => $unit ? $this->spp()->opsiSpd($unit)->values() : []]);
    }

    /** Pilihan SPJ acuan SPP GU: ?filter[unit]= */
    public function opsiSpj(Request $request): JsonResponse
    {
        $unit = (int) data_get($request->input('filter', []), 'unit', 0);

        return response()->json(['results' => $unit ? $this->spp()->opsiSpj($unit, $request->integer('kecuali') ?: null)->values() : []]);
    }
}
