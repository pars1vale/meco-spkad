<?php

namespace App\Http\Controllers\Dpa;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Models\Dpa\Dpa;
use App\Models\Penjadwalan\Jadwal;
use App\Services\Dpa\DpaService;
use App\Services\MasterData\MasterDataService;
use App\Services\Penganggaran\RenjaService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Langkah 9: Daftar DPA (baca saja) + pembentukan, aksi alur per baris & massal, halaman detail. */
class DpaController extends MasterDataController
{
    protected string $route = 'dpa';

    /** Tidak dipakai (baca_saja); permission halaman dicek middleware route. */
    protected string|array $izin = 'dpa';

    private const AKSI = [
        'ajukan' => ['label' => 'Ajukan', 'ikon' => 'ki-send', 'warna' => 'success', 'konfirmasi' => 'Ajukan DPA ini ke TAPD?'],
        'verifikasi' => ['label' => 'Verifikasi', 'ikon' => 'ki-check', 'warna' => 'primary', 'konfirmasi' => 'Nyatakan DPA ini sudah diverifikasi TAPD?'],
        'kembalikan' => ['label' => 'Kembalikan', 'ikon' => 'ki-arrow-circle-left', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Kembalikan DPA ini ke draft untuk diajukan ulang?'],
        'sahkan' => ['label' => 'Sahkan', 'ikon' => 'ki-verify', 'warna' => 'success', 'konfirmasi' => 'Sahkan DPA ini? Penandatangan PPKD dicatat saat ini.'],
        'kunci' => ['label' => 'Kunci', 'ikon' => 'ki-lock', 'warna' => 'dark', 'konfirmasi' => 'Kunci DPA ini?'],
    ];

    private const PESAN = [
        'ajukan' => 'diajukan ke TAPD', 'verifikasi' => 'diverifikasi TAPD', 'kembalikan' => 'dikembalikan ke draft',
        'sahkan' => 'disahkan BUD', 'kunci' => 'dikunci',
    ];

    private const MASSAL = [
        'ajukan' => ['izin' => 'dpa.ajukan', 'label' => 'Ajukan semua draft', 'ikon' => 'ki-send'],
        'verifikasi' => ['izin' => 'dpa.verifikasi', 'label' => 'Verifikasi semua', 'ikon' => 'ki-check'],
        'sahkan' => ['izin' => 'dpa.sahkan', 'label' => 'Sahkan semua', 'ikon' => 'ki-verify'],
        'kunci' => ['izin' => 'dpa.kunci', 'label' => 'Kunci semua', 'ikon' => 'ki-lock'],
    ];

    protected function service(): MasterDataService
    {
        return $this->dpa();
    }

    private function dpa(): DpaService
    {
        return app(DpaService::class);
    }

    protected function request(): string
    {
        return FormRequest::class;
    }

    protected function tampilan(): array
    {
        $svc = $this->dpa();
        $user = auth()->user();
        $daftar = $svc->daftarJadwal();
        $bawaan = $svc->jadwalDefault();

        $tombol = [];
        if ($user->can('dpa.generate')) {
            foreach ($daftar as $j) {
                if (array_sum($svc->belumDibentuk($j)) > 0) {
                    $tombol[] = ['label' => 'Bentuk DPA: '.$j->nama_jadwal, 'ikon' => 'ki-add-files', 'url' => route('dpa.generate', $j->id), 'muat_ulang' => true,
                        'konfirmasi' => "DPA dibentuk dari anggaran jadwal \"{$j->nama_jadwal}\" yang sudah dikunci (rincian disalin sebagai snapshot)."];
                }
            }
        }
        if ($bawaan) {
            foreach (self::MASSAL as $aksi => $m) {
                if ($user->can($m['izin'])) {
                    $tombol[] = ['label' => $m['label'], 'ikon' => $m['ikon'], 'url' => route('dpa.massal', [$aksi, 'jadwal' => $bawaan->id]), 'muat_ulang' => true,
                        'konfirmasi' => 'Semua DPA berstatus "'.DpaService::STATUS[DpaService::MASSAL[$aksi]]."\" pada jadwal \"{$bawaan->nama_jadwal}\" dalam cakupan Anda akan diproses."];
                }
            }
        }

        return [
            'judul' => 'Daftar DPA',
            'breadcrumb' => ['DPA', 'Daftar DPA'],
            'baca_saja' => true,
            'tombol' => $tombol,
            'sebelum' => ['view' => 'dpa._ringkasan', 'data' => [
                'ringkasan' => $daftar->map(fn (Jadwal $j) => [
                    'jadwal' => $j, 'cek' => $svc->cekApbd($j), 'status' => $svc->jumlahStatus($j),
                ]),
                'jenis' => DpaService::JENIS,
                'labelStatus' => DpaService::STATUS,
                'bolehBentuk' => $user->can('dpa.generate'),
            ]],
            'aksi' => ['detail' => ['label' => 'Lihat DPA', 'ikon' => 'ki-eye', 'tautan' => true]] + self::AKSI,
            'kolom' => [
                ['data' => 'nomor_dpa', 'judul' => 'Nomor DPA', 'urut' => 'dpa.nomor_dpa', 'lebar' => '200px'],
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'dpa.jenis'],
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '200px'],
                ['data' => 'dokumen_teks', 'judul' => 'Sub Kegiatan', 'urut' => 'sub_kegiatan.kode_lengkap', 'lebar' => '300px'],
                ['data' => 'total_anggaran', 'judul' => 'Total', 'format' => 'uang', 'urut' => 'dpa.total_anggaran'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'dpa.status'],
            ],
            'form' => [],
            'filter' => [
                ['nama' => 'jadwal', 'label' => 'Semua jadwal', 'tipe' => 'select', 'bawaan' => $bawaan?->id,
                    'opsi' => $daftar->pluck('nama_jadwal', 'id')->all()],
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => DpaService::JENIS],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => DpaService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'jenis_teks' => DpaService::JENIS[$model->jenis],
            'unit_teks' => $model->unit->kode_unit.' '.$model->unit->nama_unit,
            'dokumen_teks' => $model->jenis === 'belanja' ? $model->subKegBl->subKegiatan->kode_lengkap.' '.$model->subKegBl->subKegiatan->nama_sub_kegiatan : '-',
            'status_teks' => DpaService::STATUS[$model->status] ?? $model->status,
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['detail' => route('dpa.detail', $model->id)];
        foreach ($this->dpa()->aksiTersedia($model) as $a) {
            $aksi[$a] = route('dpa.aksi', [$model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => false, 'delete' => false];
    }

    // ------------------------------------------------------------------ detail & aksi

    public function detail(int $id): View
    {
        $svc = $this->dpa();
        /** @var Dpa $m */
        $m = $svc->cari($id);
        $m->load(['subKegBl.subKegiatan.kegiatan.program', 'approvalLogs.pegawai.pegawaiProfil',
            'rincian' => fn ($q) => $q->orderBy('urutan'), 'rincian.akun', 'rincian.satuan', 'rincian.sumberdanaSubkeg.sumberDana']);

        $asal = $m->rincian->pluck('id_rincian_asal')->filter()->all();
        $koefisien = $asal ? DB::table('rka_koefisien as c')->join('satuan as s', 's.id', '=', 'c.id_satuan')->whereIn('c.id_rincian', $asal)
            ->orderBy('c.urutan')->get(['c.id_rincian', 'c.volume', 's.nama_satuan'])->groupBy('id_rincian')
            ->map(fn ($c) => $c->map(fn ($k) => rtrim(rtrim(number_format((float) $k->volume, 4, ',', '.'), '0'), ',').' '.$k->nama_satuan)->implode(' × '))
            ->all() : [];
        $rak = $asal ? DB::table('rak_rincian')->whereIn('id_rincian', $asal)->groupBy('bulan')->selectRaw('bulan, SUM(nilai) AS nilai')->pluck('nilai', 'bulan')->all() : [];

        return view('dpa.detail', [
            'm' => $m,
            'judul' => $svc->label($m),
            'jenis' => DpaService::JENIS[$m->jenis],
            'status' => DpaService::STATUS[$m->status] ?? $m->status,
            'perAkun' => $m->rincian->groupBy('id_akun'),
            'koefisien' => $koefisien,
            'rak' => $rak,
            'bulan' => RenjaService::BULAN,
            'aksi' => collect($svc->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + ['url' => route('dpa.aksi', [$m->id, $a])]])->all(),
            'kembali' => route('dpa.index'),
        ]);
    }

    public function aksi(Request $request, int $id, string $aksi): JsonResponse
    {
        $svc = $this->dpa();
        $m = $svc->jalankan($svc->cari($id), $aksi, $request->input('alasan'));

        return response()->json(['message' => 'DPA "'.$svc->label($m->load(['unit', 'subKegBl.subKegiatan'])).'" '.self::PESAN[$aksi].'.']);
    }

    public function massal(Request $request, string $aksi): JsonResponse
    {
        $h = $this->dpa()->massal($aksi, $request->integer('jadwal') ?: null);
        if ($h['diproses'] === 0) {
            return response()->json(['message' => 'Tidak ada DPA yang dapat diproses.'.($h['alasan'] ? " {$h['alasan']}" : '')], 422);
        }

        return response()->json(['message' => "{$h['diproses']} DPA ".self::PESAN[$aksi].", {$h['dilewati']} dilewati."
            .($h['alasan'] ? " Contoh alasan dilewati: {$h['alasan']}" : '')]);
    }

    public function generate(int $jadwal): JsonResponse
    {
        $j = Jadwal::query()->where('tahun_anggaran', session('tahun_anggaran'))->findOrFail($jadwal);
        $h = $this->dpa()->generate($j);

        return response()->json(['message' => sprintf('DPA dibentuk: %d belanja, %d pendapatan, %d pembiayaan.', $h['belanja'], $h['pendapatan'], $h['pembiayaan'])]);
    }
}
