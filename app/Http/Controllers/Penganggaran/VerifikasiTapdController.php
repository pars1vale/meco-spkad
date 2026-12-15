<?php

namespace App\Http\Controllers\Penganggaran;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Models\Penganggaran\RkaPembiayaan;
use App\Models\Penganggaran\RkaRincian;
use App\Models\Penganggaran\SubKegBl;
use App\Models\Penjadwalan\Jadwal;
use App\Services\MasterData\MasterDataService;
use App\Services\Penganggaran\RenjaService;
use App\Services\Penganggaran\RkaPembiayaanService;
use App\Services\Penganggaran\VerifikasiTapdService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 8e: kotak masuk Verifikasi TAPD (daftar baca saja + halaman detail + aksi verifikasi/validasi/tolak). */
class VerifikasiTapdController extends MasterDataController
{
    protected string $route = 'penganggaran.verifikasi';

    /** Tidak dipakai (baca_saja); permission halaman dicek middleware route. */
    protected string|array $izin = 'renja';

    private const AKSI = [
        'verifikasi' => ['label' => 'Verifikasi', 'ikon' => 'ki-check', 'warna' => 'primary',
            'konfirmasi' => 'Tandai dokumen ini sedang diverifikasi TAPD?'],
        'validasi' => ['label' => 'Validasi', 'ikon' => 'ki-check-circle', 'warna' => 'success',
            'konfirmasi' => 'Validasi dokumen ini? Dokumen yang divalidasi siap ditetapkan.'],
        'tolak' => ['label' => 'Tolak', 'ikon' => 'ki-cross-circle', 'warna' => 'danger', 'alasan' => true,
            'konfirmasi' => 'Tolak dan kembalikan dokumen ini ke pengusul?'],
    ];

    protected function service(): MasterDataService
    {
        return $this->verifikasi();
    }

    private function verifikasi(): VerifikasiTapdService
    {
        return app(VerifikasiTapdService::class);
    }

    protected function request(): string
    {
        return FormRequest::class;
    }

    protected function tampilan(): array
    {
        $jenis = $this->verifikasi()->jenisDiizinkan();

        return [
            'judul' => 'Verifikasi TAPD',
            'breadcrumb' => ['Penganggaran', 'Verifikasi TAPD'],
            'baca_saja' => true,
            'aksi' => ['detail' => ['label' => 'Periksa dokumen', 'ikon' => 'ki-eye', 'tautan' => true]] + self::AKSI,
            'kolom' => [
                ['data' => 'jenis_teks', 'judul' => 'Jenis', 'urut' => 'antrian.jenis', 'lebar' => '150px'],
                ['data' => 'nama_unit', 'judul' => 'Unit', 'urut' => 'antrian.kode_unit', 'lebar' => '175px'],
                ['data' => 'dokumen_teks', 'judul' => 'Dokumen', 'urut' => 'antrian.kode', 'lebar' => '300px'],
                ['data' => 'nilai', 'judul' => 'Nilai', 'format' => 'uang', 'urut' => 'antrian.nilai'],
                ['data' => 'diajukan_teks', 'judul' => 'Diajukan', 'urut' => 'antrian.diajukan_pada'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'antrian.status'],
            ],
            'form' => [],
            'filter' => [
                ['nama' => 'jenis', 'label' => 'Semua jenis', 'tipe' => 'select', 'opsi' => $jenis],
                ['nama' => 'jadwal', 'label' => 'Semua jadwal', 'tipe' => 'select', 'bawaan' => app(RenjaService::class)->jadwalDefault()?->id,
                    'opsi' => Jadwal::query()->where('tahun_anggaran', session('tahun_anggaran'))->orderByDesc('waktu_mulai')->pluck('nama_jadwal', 'id')->all()],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status (selain draft)', 'tipe' => 'select', 'bawaan' => 'menunggu', 'opsi' => VerifikasiTapdService::FILTER_STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        $jenis = VerifikasiTapdService::JENIS[$model->jenis]['judul'];
        if ($model->jenis === 'rka_pembiayaan') {
            $jenis .= ' ('.(str_starts_with($model->kode, RkaPembiayaanService::ARAH['penerimaan']) ? 'penerimaan' : 'pengeluaran').')';
        }

        return array_merge(parent::baris($model), [
            'id' => $model->jenis.'-'.$model->id,
            'jenis_teks' => $jenis,
            'dokumen_teks' => $this->verifikasi()->label($model),
            'diajukan_teks' => $model->diajukan_pada?->format('d-m-Y H:i') ?? '-',
            'status_teks' => RenjaService::STATUS[$model->status] ?? $model->status,
        ]);
    }

    /** Hanya mempertimbangkan status & permission; pemisahan tugas dicek saat dijalankan. */
    protected function aksiBaris(Model $model): array
    {
        $aksi = ['detail' => route('penganggaran.verifikasi.detail', [$model->jenis, $model->id])];
        $izin = VerifikasiTapdService::JENIS[$model->jenis]['izin'];
        if (! auth()->user()->canAny($izin)) {
            return $aksi;
        }
        $tersedia = match ($model->status) {
            'diajukan' => ['verifikasi', 'tolak'],
            'verifikasi_tapd' => ['validasi', 'tolak'],
            default => [],
        };
        foreach ($tersedia as $a) {
            $aksi[$a] = route('penganggaran.verifikasi.aksi', [$model->jenis, $model->id, $a]);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => false, 'delete' => false];
    }

    // ------------------------------------------------------------------ halaman detail & aksi

    public function detail(string $jenis, int $id): View
    {
        $v = $this->verifikasi();
        $m = $v->dokumen($jenis, $id);
        $m->load(['unit', 'jadwal', 'approvalLogs.pegawai.pegawaiProfil']);
        $user = auth()->user();

        $data = [
            'jenis' => $jenis,
            'jenisTeks' => VerifikasiTapdService::JENIS[$jenis]['judul'],
            'm' => $m,
            'judul' => $v->labelDokumen($jenis, $m),
            'status' => RenjaService::STATUS[$m->status] ?? $m->status,
            'aksi' => collect($v->aksiTersedia($m))->mapWithKeys(fn ($a) => [$a => self::AKSI[$a] + [
                'url' => route('penganggaran.verifikasi.aksi', [$jenis, $m->id, $a]),
            ]])->all(),
            'kembali' => route('penganggaran.verifikasi.index'),
        ];

        if ($m instanceof SubKegBl) {
            $m->load(['subKegiatan.kegiatan.program', 'sumberdana.sumberDana', 'indikator.satuan']);
            $data += [
                'paguAcuan' => RenjaService::paguAcuan($m),
                'totalDana' => (string) $m->sumberdana->sum('nominal'),
                'jenisIndikator' => RenjaService::JENIS_INDIKATOR,
                'bulan' => RenjaService::BULAN,
                // ringkasan rincian per akun
                'perAkun' => RkaRincian::query()->whereIn('id_kelompok', $m->kelompok()->select('id'))
                    ->join('akun', 'akun.id', '=', 'rka_rincian.id_akun')
                    ->groupBy('akun.kode_akun', 'akun.nama_akun')->orderBy('akun.kode_akun')
                    ->selectRaw('akun.kode_akun, akun.nama_akun, COUNT(*) as jumlah, SUM(rka_rincian.total_harga) as total')->get(),
                'tautan' => array_filter([
                    'Detail Renja' => $user->can('renja.view') ? route('penganggaran.renja.detail', $m->id) : null,
                    'Rincian RKA Belanja' => $user->can('rka-belanja.view') ? route('penganggaran.rka-belanja.rincian', $m->id) : null,
                    'Anggaran Kas (RAK)' => $user->can('rak.view') ? route('penganggaran.rak.isi', $m->id) : null,
                ]),
            ];
        } else {
            $m->load(['akun', 'sumberDana']);
            if ($m instanceof RkaPembiayaan) {
                $data['jenisTeks'] .= ' ('.RkaPembiayaanService::arah($m->akun->kode_akun).')';
            }
        }

        return view('penganggaran.verifikasi.detail', $data);
    }

    public function aksi(Request $request, string $jenis, int $id, string $aksi): JsonResponse
    {
        $v = $this->verifikasi();
        $m = $v->jalankan($jenis, $id, $aksi, $request->input('alasan'));
        $pesan = ['verifikasi' => 'sedang diverifikasi TAPD', 'validasi' => 'divalidasi', 'tolak' => 'ditolak dan dikembalikan ke pengusul'][$aksi];

        return response()->json(['message' => '"'.$v->labelDokumen($jenis, $m).'" '.$pesan.'.']);
    }
}
