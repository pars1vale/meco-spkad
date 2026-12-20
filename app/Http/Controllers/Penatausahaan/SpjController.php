<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\SpjRequest;
use App\Models\Penatausahaan\PihakKetiga;
use App\Models\Penatausahaan\Spj;
use App\Models\Penatausahaan\Spp;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Penatausahaan\SpjService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 12e: F09 Daftar SPJ (+ header lewat modal), F10 halaman bukti, aksi alur per baris (F11 di PengesahanSpjController). */
class SpjController extends MasterDataController
{
    protected string $route = 'penatausahaan.spj';

    /** Tidak ada permission spj.delete: hapus draft mengikuti spj.edit. */
    public const IZIN = ['view' => 'spj.view', 'create' => 'spj.create', 'edit' => 'spj.edit', 'delete' => 'spj.edit'];

    protected string|array $izin = self::IZIN;

    public const AKSI = [
        'ajukan' => ['label' => 'Ajukan ke PPK-SKPD', 'ikon' => 'ki-send', 'warna' => 'success', 'konfirmasi' => 'Ajukan SPJ ini untuk disahkan PPK-SKPD?'],
        'sahkan' => ['label' => 'Sahkan', 'ikon' => 'ki-verify', 'warna' => 'primary',
            'konfirmasi' => 'Sahkan SPJ ini? Nilainya diakui sebagai realisasi dan (UP/GU) dapat diajukan penggantiannya lewat SPP GU.'],
        'tolak' => ['label' => 'Tolak', 'ikon' => 'ki-arrow-circle-left', 'warna' => 'warning', 'alasan' => true,
            'konfirmasi' => 'Tolak SPJ ini? Bendahara memperbaiki lalu mengajukan ulang.'],
    ];

    private const PESAN = ['ajukan' => 'diajukan', 'sahkan' => 'disahkan', 'tolak' => 'ditolak'];

    protected function service(): MasterDataService
    {
        return $this->spj();
    }

    protected function spj(): SpjService
    {
        return app(SpjService::class);
    }

    protected function request(): string
    {
        return SpjRequest::class;
    }

    protected function tampilan(): array
    {
        $tahun = (int) session('tahun_anggaran', now()->year);

        return [
            'judul' => 'SPJ',
            'breadcrumb' => ['Penatausahaan Pengeluaran', 'SPJ'],
            'sebelum' => ['view' => 'penatausahaan.spj._info', 'data' => ['jadwal' => app(SisaPaguService::class)->jadwalDpaAktif($tahun)]],
            'aksi' => ['rincian' => ['label' => 'Buka rincian', 'ikon' => 'ki-eye', 'tautan' => true]] + self::AKSI,
            'kolom' => [
                ['data' => 'nomor_teks', 'judul' => 'Nomor SPJ', 'urut' => 'spj.nomor_urut', 'lebar' => '170px'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'spj.jenis'],
                ['data' => 'periode_teks', 'judul' => 'Periode', 'urut' => 'spj.periode_akhir'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '220px'],
                ['data' => 'rincian_count', 'judul' => 'Bukti', 'format' => 'angka'],
                ['data' => 'total_spj', 'judul' => 'Total SPJ', 'urut' => 'spj.total_spj', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'spj.status'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'kunci_saat_ubah' => true],
                ['nama' => 'jenis', 'label' => 'Jenis SPJ', 'tipe' => 'select', 'opsi' => SpjService::JENIS, 'wajib' => true, 'kunci_saat_ubah' => true,
                    'bantuan' => 'UP/GU: pertanggungjawaban uang persediaan (dasar SPP GU). TU: pertanggungjawaban tambahan uang.'],
                ['nama' => 'periode_awal', 'label' => 'Awal periode', 'tipe' => 'tanggal', 'wajib' => true, 'bawaan' => now()->startOfMonth()->toDateString(), 'lebar' => 6],
                ['nama' => 'periode_akhir', 'label' => 'Akhir periode', 'tipe' => 'tanggal', 'wajib' => true, 'bawaan' => now()->toDateString(), 'lebar' => 6],
            ],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => SpjService::JENIS],
                ['nama' => 'bulan', 'label' => 'Semua bulan', 'tipe' => 'select', 'opsi' => \App\Services\Spd\KebijakanSpdService::BULAN],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => SpjService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        /** @var Spj $model */
        return array_merge(parent::baris($model), [
            'nomor_teks' => $model->nomor_spj ?: '— (draft #'.$model->id.')',
            'jenis_teks' => SpjService::JENIS[$model->jenis] ?? $model->jenis,
            'periode_teks' => $model->periode_awal->format('d-m-Y').' s.d. '.$model->periode_akhir->format('d-m-Y'),
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'status_teks' => SpjService::STATUS[$model->status] ?? $model->status,
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['rincian' => route('penatausahaan.spj.rincian', $model->id)];
        foreach ($this->spj()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('penatausahaan.spj.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => in_array($model->status, ['draft', 'ditolak'], true), 'delete' => $model->status === 'draft' && blank($model->nomor_spj)];
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_unit' => app(UnitService::class)->label($model->unit)];
    }

    // ------------------------------------------------------------------ rincian (F10) & aksi

    public function rincian(int $id): View
    {
        $svc = $this->spj();
        /** @var Spj $m */
        $m = $svc->cari($id);
        $m->load(['rincian.pihakKetiga', 'approvalLogs.pegawai.pegawaiProfil']);
        $posisi = app(SisaPaguService::class)->rincian($m->id_unit, ['tahun' => $m->tahun_anggaran, 'kecuali_spj' => $m->id]);
        $boleh = in_array($m->status, ['draft', 'ditolak'], true) && auth()->user()->can('spj.edit');

        return view('penatausahaan.spj.rincian', [
            'm' => $m,
            'status' => SpjService::STATUS[$m->status] ?? $m->status,
            'jenis' => SpjService::JENIS[$m->jenis],
            'rincian' => $m->rincian->sortBy([['tanggal_bukti', 'asc'], ['id', 'asc']])->map(fn ($r) => [
                'id_dpa_rincian' => $r->id_dpa_rincian, 'tanggal_bukti' => $r->tanggal_bukti->toDateString(), 'nomor_bukti' => $r->nomor_bukti,
                'uraian' => $r->uraian, 'id_pihak_ketiga' => $r->id_pihak_ketiga, 'nama_pihak_ketiga' => $r->pihakKetiga?->nama, 'nilai' => (string) $r->nilai,
            ] + collect($posisi->get($r->id_dpa_rincian) ?? ['kode_sub_kegiatan' => '?', 'nama_sub_kegiatan' => 'Rincian tidak ada di DPA aktif',
                'kode_akun' => '', 'nama_akun' => '', 'sisa' => '0.00'])->only(['kode_sub_kegiatan', 'nama_sub_kegiatan', 'kode_akun', 'nama_akun', 'sisa'])->all())->values(),
            'pihakKetiga' => $boleh ? PihakKetiga::query()->where('active', true)->orderBy('nama')->limit(1000)->pluck('nama', 'id') : collect(),
            'kas' => $svc->kas($m->id_unit, $m->tahun_anggaran, $m->jenis, $m->id),
            'alasanTolak' => $svc->alasanTolak($m),
            'sppGu' => $m->jenis === 'UP_GU' ? Spp::query()->where('id_spj', $m->id)->where('status', '!=', 'dibatalkan')->first() : null,
            'masalah' => in_array($m->status, ['draft', 'ditolak', 'diajukan'], true) ? $svc->periksa($m) : [],
            'bolehUbah' => $boleh,
            'aksi' => collect($svc->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + ['url' => route('penatausahaan.spj.aksi', [$m->id, $a])]])->all(),
            'kembali' => url()->previous() === url()->current() ? route('penatausahaan.spj.index') : url()->previous(route('penatausahaan.spj.index')),
        ]);
    }

    public function simpanRincian(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'baris' => 'present|array|max:1000',
            'baris.*.id_dpa_rincian' => 'required|integer',
            'baris.*.tanggal_bukti' => 'required|date_format:Y-m-d',
            'baris.*.nomor_bukti' => 'required|string|max:100',
            'baris.*.uraian' => 'required|string|max:1000',
            'baris.*.id_pihak_ketiga' => 'nullable|integer',
            'baris.*.nilai' => 'required|numeric|gt:0|max:9999999999999999',
        ], [], ['baris.*.nilai' => 'nilai bukti', 'baris.*.tanggal_bukti' => 'tanggal bukti', 'baris.*.nomor_bukti' => 'nomor bukti', 'baris.*.uraian' => 'uraian bukti']);
        $this->spj()->simpanRincian($this->spj()->cari($id), $data['baris']);

        return response()->json(['message' => 'Bukti SPJ disimpan.']);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->spj();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->input('alasan'));

        return response()->json(['message' => 'SPJ "'.$svc->label($m).'" '.self::PESAN[$aksi].'.']);
    }
}
