<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penatausahaan\StsRequest;
use App\Models\Penatausahaan\Sts;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penatausahaan\StsService;
use App\Services\Penatausahaan\TbpService;
use App\Services\Spd\KebijakanSpdService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Langkah 12g3: P02 Daftar STS pendapatan (bendahara penerimaan) + halaman rincian & aksi alur bersama semua jenis STS
 * (STS pengembalian 12g4 memakai halaman rincian & route aksi yang sama).
 */
class StsController extends MasterDataController
{
    protected string $route = 'penatausahaan.sts';

    /** Kelompok jenis yang dikelola daftar ini. */
    protected string $kelompok = 'pendapatan';

    /** Tidak ada permission sts.delete: hapus draft mengikuti sts.edit. */
    public const IZIN = ['view' => 'sts.view', 'create' => 'sts.create', 'edit' => 'sts.edit', 'delete' => 'sts.edit'];

    protected string|array $izin = self::IZIN;

    public const AKSI = [
        'ajukan' => ['label' => 'Ajukan ke BUD', 'ikon' => 'ki-send', 'warna' => 'success', 'konfirmasi' => 'Ajukan STS ini untuk diterima BUD / Kuasa BUD?'],
        'terima' => ['label' => 'Terima', 'ikon' => 'ki-verify', 'warna' => 'primary',
            'konfirmasi' => 'Setoran sudah masuk RKUD sesuai rekening koran / nota kredit? Nilainya diakui sebagai realisasi.',
            'isian' => [['nama' => 'tanggal_terima', 'label' => 'Tanggal masuk RKUD', 'tipe' => 'date'], ['nama' => 'no_ref_bank', 'label' => 'No. referensi bank / nota kredit', 'tipe' => 'text']]],
        'tolak' => ['label' => 'Tolak', 'ikon' => 'ki-arrow-circle-left', 'warna' => 'warning', 'alasan' => true,
            'konfirmasi' => 'Tolak STS ini? Bendahara memperbaiki lalu mengajukan ulang, atau membatalkannya.'],
        'batal' => ['label' => 'Batalkan', 'ikon' => 'ki-cross-circle', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Batalkan STS ini? Rinciannya (mis. TBP) dapat disetor lewat STS lain.'],
    ];

    private const PESAN = ['ajukan' => 'diajukan', 'terima' => 'diterima', 'tolak' => 'ditolak', 'batal' => 'dibatalkan'];

    protected function service(): MasterDataService
    {
        return $this->sts()->kelompok($this->kelompok);
    }

    protected function sts(): StsService
    {
        return app(StsService::class);
    }

    protected function request(): string
    {
        return StsRequest::class;
    }

    protected function aksiTampil(): array
    {
        return ['rincian' => ['label' => 'Buka rincian', 'ikon' => 'ki-eye', 'tautan' => true]]
            + array_replace_recursive(self::AKSI, ['terima' => ['isian' => [['bawaan' => now()->toDateString()]]]]);
    }

    protected function tampilan(): array
    {
        $jenis = array_intersect_key(StsService::JENIS, array_flip(StsService::KELOMPOK[$this->kelompok]));

        return [
            'judul' => 'STS Pendapatan',
            'breadcrumb' => ['Penatausahaan Penerimaan', 'STS'],
            'sebelum' => ['view' => 'penatausahaan.sts._info', 'data' => ['kelompok' => $this->kelompok]],
            'aksi' => $this->aksiTampil(),
            'kolom' => $this->kolom(),
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'kunci_saat_ubah' => true],
                ['nama' => 'jenis', 'label' => 'Jenis', 'tipe' => 'select', 'opsi' => $jenis, 'wajib' => true, 'bawaan' => array_key_first($jenis), 'kunci_saat_ubah' => true],
                ['nama' => 'tanggal_sts', 'label' => 'Tanggal setor', 'tipe' => 'tanggal', 'wajib' => true, 'bawaan' => now()->toDateString(), 'lebar' => 6],
                ['nama' => 'id_rkud', 'label' => 'RKUD tujuan', 'tipe' => 'select', 'opsi' => $this->sts()->opsiRkud()->all(), 'wajib' => true, 'lebar' => 6],
                ['nama' => 'uraian', 'label' => 'Uraian', 'tipe' => 'textarea', 'wajib' => true],
            ],
            'filter' => $this->filter($jenis),
        ];
    }

    protected function kolom(): array
    {
        return [
            ['data' => 'nomor_teks', 'judul' => 'Nomor STS', 'urut' => 'sts.nomor_urut', 'lebar' => '170px'],
            ['data' => 'tanggal_teks', 'judul' => 'Tanggal setor', 'urut' => 'sts.tanggal_sts'],
            ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'sts.jenis'],
            ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '220px'],
            ['data' => 'total', 'judul' => 'Total', 'urut' => 'sts.total', 'format' => 'uang'],
            ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'sts.status'],
        ];
    }

    protected function filter(array $jenis): array
    {
        return array_values(array_filter([
            count($jenis) > 1 ? ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => $jenis] : null,
            ['nama' => 'bulan', 'label' => 'Semua bulan', 'tipe' => 'select', 'opsi' => KebijakanSpdService::BULAN],
            ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
            ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => StsService::STATUS],
        ]));
    }

    protected function baris(Model $model): array
    {
        /** @var Sts $model */
        return array_merge(parent::baris($model), [
            'nomor_teks' => $model->nomor_sts ?: '— (draft #'.$model->id.')',
            'tanggal_teks' => $model->tanggal_sts->format('d-m-Y'),
            'jenis_teks' => StsService::JENIS[$model->jenis] ?? $model->jenis,
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'status_teks' => StsService::STATUS[$model->status] ?? $model->status,
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['rincian' => route('penatausahaan.sts.rincian', $model->id)];
        foreach ($this->sts()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('penatausahaan.sts.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => in_array($model->status, ['draft', 'ditolak'], true), 'delete' => $model->status === 'draft' && blank($model->nomor_sts)];
    }

    protected function teksPilihan(Model $model): array
    {
        return ['id_unit' => app(UnitService::class)->label($model->unit)];
    }

    // ------------------------------------------------------------------ rincian & aksi (semua jenis)

    public function rincian(int $id): View
    {
        $svc = $this->sts();
        /** @var Sts $m */
        $m = $svc->cari($id);
        $m->load(['rincian.akun', 'rincian.tbp', 'rkud.bank', 'rekeningSkpd.bank', 'approvalLogs.pegawai.pegawaiProfil']);
        $boleh = in_array($m->status, ['draft', 'ditolak'], true) && auth()->user()->can(StsService::izin($m->jenis).'.edit');
        $pendapatan = $m->jenis === 'PENDAPATAN';

        return view('penatausahaan.sts.rincian', [
            'm' => $m,
            'status' => StsService::STATUS[$m->status] ?? $m->status,
            'jenis' => StsService::JENIS[$m->jenis],
            'tbpDisetor' => $pendapatan ? $m->rincian->groupBy('id_tbp')->map(fn ($g) => ['tbp' => $g->first()->tbp, 'rincian' => $g])->values() : collect(),
            'tbpSiap' => $pendapatan && $boleh ? $svc->tbpSiapSetor($m->id_unit, (int) $m->tahun_anggaran, $m->id) : collect(),
            'caraTbp' => TbpService::CARA,
            'kasSisa' => in_array($m->jenis, ['SISA_UP', 'SISA_TU'], true) ? $svc->kasSisa($m) : null,
            'contra' => $m->jenis === 'CONTRA_POS' ? $this->barisContra($m, $boleh) : collect(),
            'alasan' => $svc->alasan($m),
            'masalah' => in_array($m->status, ['draft', 'ditolak', 'diajukan'], true) ? $svc->periksa($m) : [],
            'bolehUbah' => $boleh,
            'aksi' => collect($svc->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => $this->aksiTampil()[$a] + ['url' => route('penatausahaan.sts.aksi', [$m->id, $a])]])->all(),
            'kembali' => url()->previous() === url()->current() ? route($pendapatan ? 'penatausahaan.sts.index' : 'penatausahaan.sts-pengembalian.index')
                : url()->previous(route($pendapatan ? 'penatausahaan.sts.index' : 'penatausahaan.sts-pengembalian.index')),
        ]);
    }

    /** Baris contra pos untuk halaman rincian: nilai tersimpan + posisi rincian DPA (realisasi, batas). */
    private function barisContra(Sts $m, bool $boleh): \Illuminate\Support\Collection
    {
        $posisi = $boleh ? $this->sts()->batasContra($m) : collect();

        return $m->rincian->map(fn ($r) => ['id_dpa_rincian' => $r->id_dpa_rincian, 'kode_akun' => $r->akun?->kode_akun, 'nama_akun' => $r->akun?->nama_akun,
            'uraian' => $r->uraian, 'nilai' => (string) $r->nilai] + collect($posisi->get($r->id_dpa_rincian) ?? [])
            ->only(['kode_sub_kegiatan', 'nama_sub_kegiatan', 'realisasi', 'batas_contra'])->all())->values();
    }

    public function simpanPengembalian(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'baris' => 'present|array|max:500',
            'baris.*.id_dpa_rincian' => 'nullable|integer',
            'baris.*.uraian' => 'nullable|string|max:1000',
            'baris.*.nilai' => 'required|numeric|gt:0|max:9999999999999999',
        ], [], ['baris.*.nilai' => 'nilai setoran']);
        $this->sts()->simpanPengembalian($this->sts()->cari($id), $data['baris']);

        return response()->json(['message' => 'Rincian setoran disimpan.']);
    }

    public function simpanTbp(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['tbp' => 'present|array|max:1000', 'tbp.*' => 'integer']);
        $this->sts()->simpanTbp($this->sts()->cari($id), $data['tbp']);

        return response()->json(['message' => 'TBP yang disetor disimpan.']);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->sts();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->only(['alasan', 'tanggal_terima', 'no_ref_bank']));

        return response()->json(['message' => 'STS "'.$svc->label($m).'" '.self::PESAN[$aksi].'.']);
    }
}
