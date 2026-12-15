<?php

namespace App\Services\Penganggaran;

use App\Exceptions\AturanBisnisException;
use App\Models\Penganggaran\AntrianVerifikasi;
use App\Models\Penganggaran\RkaPembiayaan;
use App\Models\Penganggaran\RkaPendapatan;
use App\Models\Penganggaran\SubKegBl;
use App\Models\Sistem\ApprovalLog;
use App\Models\User;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 8e: kotak masuk Verifikasi TAPD.
 *
 * Satu daftar gabungan dokumen anggaran yang sudah diajukan (sub kegiatan + RKA belanja, RKA pendapatan,
 * RKA pembiayaan), dibatasi TA aktif, cakupan unit, dan jenis yang boleh diverifikasi user.
 * Alur (config/dokumen_workflow.php): diajukan → verifikasi → verifikasi_tapd → validasi → divalidasi;
 * tolak (alasan wajib) dari diajukan / verifikasi_tapd → ditolak (pengusul memperbaiki lalu mengajukan ulang).
 * Pemisahan tugas & permission dicek DokumenWorkflowService; di sini ditambah: jadwal belum dikunci.
 */
class VerifikasiTapdService extends MasterDataService
{
    /** alias morph => [judul, permission verifikasi (salah satu), service modul] */
    public const JENIS = [
        'sub_keg_bl' => ['judul' => 'Sub Kegiatan & RKA Belanja', 'izin' => ['renja.verifikasi', 'rka-belanja.verifikasi'], 'service' => RenjaService::class],
        'rka_pendapatan' => ['judul' => 'RKA Pendapatan', 'izin' => ['rka-pendapatan.verifikasi'], 'service' => RkaPendapatanService::class],
        'rka_pembiayaan' => ['judul' => 'RKA Pembiayaan', 'izin' => ['rka-pembiayaan.verifikasi'], 'service' => RkaPembiayaanService::class],
    ];

    public const AKSI = ['verifikasi', 'validasi', 'tolak'];

    /** Filter status: 'menunggu' = belum selesai diverifikasi. */
    public const FILTER_STATUS = [
        'menunggu' => 'Menunggu (diajukan & diverifikasi)',
        'diajukan' => 'Diajukan',
        'verifikasi_tapd' => 'Diverifikasi TAPD',
        'divalidasi' => 'Divalidasi',
        'ditolak' => 'Ditolak',
        'ditetapkan' => 'Ditetapkan',
        'dikunci' => 'Dikunci',
    ];

    public function __construct(private readonly DokumenWorkflowService $workflow) {}

    protected function model(): string
    {
        return AntrianVerifikasi::class;
    }

    public function kolomCari(): array
    {
        return ['antrian.kode', 'antrian.nama', 'antrian.uraian', 'antrian.nama_unit', 'antrian.kode_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'antrian.diajukan_pada';
    }

    /** @return array<string, string> jenis => judul yang boleh diverifikasi user */
    public function jenisDiizinkan(?User $user = null): array
    {
        $user ??= auth()->user();

        return collect(self::JENIS)->filter(fn ($j) => $user?->canAny($j['izin']))->map(fn ($j) => $j['judul'])->all();
    }

    public function query(array $filter = []): Builder
    {
        $jenis = array_keys($this->jenisDiizinkan());
        if (! empty($filter['jenis'])) {
            $jenis = array_values(array_intersect($jenis, [$filter['jenis']]));
        }

        $bagian = array_map(fn ($j) => $this->sumber($j), $jenis);
        $union = array_shift($bagian);
        if ($union === null) {
            // tidak ada jenis yang boleh/cocok: kolom tetap seragam, hasil kosong
            return AntrianVerifikasi::query()->fromSub($this->sumber('sub_keg_bl')->whereRaw('1 = 0'), 'antrian')->select('antrian.*');
        }
        foreach ($bagian as $b) {
            $union->unionAll($b);
        }

        $status = $filter['status'] ?? null;

        return AntrianVerifikasi::query()->fromSub($union, 'antrian')->select('antrian.*')
            ->when($filter['jadwal'] ?? null, fn ($q, $v) => $q->where('antrian.id_jadwal', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('antrian.id_unit', $v)->orWhere('antrian.id_induk', $v)))
            ->when($status === 'menunggu', fn ($q) => $q->whereIn('antrian.status', ['diajukan', 'verifikasi_tapd']))
            ->when($status && $status !== 'menunggu', fn ($q) => $q->where('antrian.status', $status));
    }

    /** Subquery satu jenis dengan kolom seragam; dokumen draft tidak masuk kotak masuk. */
    private function sumber(string $jenis): \Illuminate\Database\Query\Builder
    {
        $model = new (self::kelasModel($jenis));
        $t = $model->getTable();
        $diajukan = ApprovalLog::query()->selectRaw('MAX(waktu)')->where('dokumen_type', $jenis)
            ->whereColumn('dokumen_id', "$t.id")->where('langkah', 'ajukan');

        $q = $model->newQuery()
            ->join('unit', 'unit.id', '=', "$t.id_unit")
            ->aksesUnit()
            ->where("$t.status", '!=', 'draft');

        if ($jenis === 'sub_keg_bl') {
            $q->join('sub_kegiatan', 'sub_kegiatan.id', '=', "$t.id_sub_kegiatan")
                ->where("$t.tahun_anggaran", $this->tahun())
                ->select(["$t.id", 'sub_kegiatan.kode_lengkap as kode', 'sub_kegiatan.nama_sub_kegiatan as nama', DB::raw('NULL as uraian'),
                    DB::raw("CASE WHEN $t.pagu_rincian > 0 THEN $t.pagu_rincian ELSE $t.pagu_indikatif END as nilai")]);
        } else {
            $q->join('jadwal', 'jadwal.id', '=', "$t.id_jadwal")
                ->join('akun', 'akun.id', '=', "$t.id_akun")
                ->where('jadwal.tahun_anggaran', $this->tahun())
                ->select(["$t.id", 'akun.kode_akun as kode', 'akun.nama_akun as nama', "$t.uraian", "$t.nilai"]);
        }

        return $q->addSelect([
            DB::raw("'$jenis' as jenis"), "$t.id_unit", 'unit.id_induk', 'unit.kode_unit', 'unit.nama_unit', "$t.id_jadwal", "$t.status",
        ])->selectSub($diajukan, 'diajukan_pada')->toBase();
    }

    /** @return class-string<Model> */
    private static function kelasModel(string $jenis): string
    {
        return match ($jenis) {
            'sub_keg_bl' => SubKegBl::class,
            'rka_pendapatan' => RkaPendapatan::class,
            'rka_pembiayaan' => RkaPembiayaan::class,
        };
    }

    public function label(Model $model): string
    {
        return trim($model->kode.' '.$model->nama.($model->uraian ? ' – '.$model->uraian : ''));
    }

    /** Dokumen asli (bukan baris antrian), lewat service modulnya: TA aktif + cakupan unit. */
    public function dokumen(string $jenis, int $id): Model
    {
        $j = self::JENIS[$jenis] ?? abort(404);
        if (! auth()->user()?->canAny($j['izin'])) {
            abort(403);
        }

        return app($j['service'])->cari($id);
    }

    public function labelDokumen(string $jenis, Model $m): string
    {
        return app(self::JENIS[$jenis]['service'])->label($m);
    }

    /** verifikasi | validasi | tolak */
    public function jalankan(string $jenis, int $id, string $aksi, ?string $alasan = null): Model
    {
        if (! in_array($aksi, self::AKSI, true)) {
            abort(404);
        }

        return $this->workflow->jalankan($this->dokumen($jenis, $id), $aksi, $alasan, function (Model $d) {
            $jadwal = $d->jadwal;
            if ($jadwal->status === 'dikunci') {
                throw new AturanBisnisException("Jadwal \"{$jadwal->nama_jadwal}\" sudah dikunci.");
            }
        });
    }

    /** Aksi verifikasi yang tersedia bagi user untuk dokumen ini. */
    public function aksiTersedia(Model $m): array
    {
        return array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($m)));
    }
}
