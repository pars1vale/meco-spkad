<?php

namespace App\Services\Dpa;

use App\Exceptions\AturanBisnisException;
use App\Models\Dpa\Dpa;
use App\Models\Organisasi\Unit;
use App\Models\Penjadwalan\Jadwal;
use App\Services\Kepegawaian\PejabatService;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 9: DPA, snapshot anggaran yang sudah ditetapkan & dikunci (batas penganggaran → penatausahaan).
 *
 * Pembentukan (dpa.generate): dari jadwal TA yang DIKUNCI pada tahap modul ANGGARAN. Satu DPA belanja per
 * sub kegiatan (rincian aktif disalin beserta id_rincian_asal/akar & id_sumberdana_subkeg), satu DPA
 * pendapatan dan satu DPA pembiayaan per unit (satu rincian per baris RKA). Dokumen yang sudah punya DPA
 * dilewati, jadi pembentukan dapat diulang tanpa duplikasi. dpa.id_unit = unit dokumen sumber (SKPD atau
 * sub unit) agar cakupan akses & PA/KPA sub unit tetap berlaku; nomor DPA memakai kode SKPD induk.
 *
 * Alur (config/dokumen_workflow.php): draft → ajukan (PA/KPA) → diajukan → verifikasi (TAPD) → verifikasi_tapd
 * → sahkan (BUD; snapshot penandatangan PPKD) → disahkan_bud → kunci (BUD) → dikunci. TAPD dapat
 * mengembalikan ke draft dengan alasan. Jadwal baru dapat dijadikan DPA aktif bila semua DPA-nya disahkan.
 */
class DpaService extends MasterDataService
{
    public const STATUS = [
        'draft' => 'Draft', 'diajukan' => 'Diajukan', 'verifikasi_tapd' => 'Diverifikasi TAPD',
        'disahkan_bud' => 'Disahkan BUD', 'dikunci' => 'Dikunci',
    ];

    public const JENIS = ['belanja' => 'Belanja', 'pendapatan' => 'Pendapatan', 'pembiayaan' => 'Pembiayaan'];

    /** Aksi per baris (urutan tampil). */
    public const AKSI = ['ajukan', 'verifikasi', 'kembalikan', 'sahkan', 'kunci'];

    /** Aksi massal: aksi => status asal. */
    public const MASSAL = ['ajukan' => 'draft', 'verifikasi' => 'diajukan', 'sahkan' => 'verifikasi_tapd', 'kunci' => 'disahkan_bud'];

    /** Status DPA yang sah dipakai penatausahaan. */
    public const STATUS_SAH = ['disahkan_bud', 'dikunci'];

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly PejabatService $pejabat,
    ) {}

    protected function model(): string
    {
        return Dpa::class;
    }

    public function kolomCari(): array
    {
        return ['dpa.nomor_dpa', 'unit.kode_unit', 'unit.nama_unit', 'sub_kegiatan.kode_lengkap', 'sub_kegiatan.nama_sub_kegiatan'];
    }

    public function urutDefault(): ?string
    {
        return 'unit.kode_unit';
    }

    public function query(array $filter = []): Builder
    {
        return Dpa::query()->select('dpa.*')
            ->join('unit', 'unit.id', '=', 'dpa.id_unit')
            ->leftJoin('sub_keg_bl', 'sub_keg_bl.id', '=', 'dpa.id_sub_keg_bl')
            ->leftJoin('sub_kegiatan', 'sub_kegiatan.id', '=', 'sub_keg_bl.id_sub_kegiatan')
            ->where('dpa.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with(['unit', 'jadwal', 'subKegBl.subKegiatan'])
            ->when($filter['jadwal'] ?? null, fn ($q, $v) => $q->where('dpa.id_jadwal', $v))
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('dpa.jenis', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('dpa.id_unit', $v)->orWhere('unit.id_induk', $v)))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('dpa.status', $v));
    }

    public function cari(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function label(Model $model): string
    {
        $isi = $model->jenis === 'belanja'
            ? $model->subKegBl->subKegiatan->kode_lengkap.' '.$model->subKegBl->subKegiatan->nama_sub_kegiatan
            : 'DPA '.self::JENIS[$model->jenis].' '.$model->unit->nama_unit;

        return trim($model->nomor_dpa.' · '.$isi, ' ·');
    }

    // ------------------------------------------------------------------ jadwal

    /** Jadwal TA berjalan yang dapat memiliki DPA: dikunci & tahap modul ANGGARAN, terbaru dulu. */
    public function daftarJadwal(): Collection
    {
        return Jadwal::query()->with('tahap')->where('tahun_anggaran', $this->tahun())->where('status', 'dikunci')
            ->whereHas('tahap', fn ($q) => $q->where('modul', 'ANGGARAN'))->orderByDesc('waktu_mulai')->get();
    }

    /** Jadwal bawaan daftar: DPA aktif, selainnya jadwal dikunci terbaru. */
    public function jadwalDefault(): ?Jadwal
    {
        $daftar = $this->daftarJadwal();

        return $daftar->firstWhere('is_dpa_aktif', true) ?? $daftar->first();
    }

    // ------------------------------------------------------------------ pembentukan

    /**
     * Jumlah dokumen anggaran dikunci yang belum memiliki DPA, per jenis.
     *
     * @return array{belanja: int, pendapatan: int, pembiayaan: int}
     */
    public function belumDibentuk(Jadwal $j): array
    {
        return [
            'belanja' => $this->subKegBelum($j)->count(),
            'pendapatan' => $this->unitBelum($j, 'pendapatan')->count(),
            'pembiayaan' => $this->unitBelum($j, 'pembiayaan')->count(),
        ];
    }

    /** @return array{belanja: int, pendapatan: int, pembiayaan: int} jumlah DPA yang dibentuk */
    public function generate(Jadwal $j): array
    {
        return DB::transaction(function () use ($j) {
            $j = Jadwal::query()->with('tahap')->lockForUpdate()->findOrFail($j->id);
            if ((int) $j->tahun_anggaran !== $this->tahun()) {
                abort(404);
            }
            if ($j->status !== 'dikunci') {
                throw new AturanBisnisException("Jadwal \"{$j->nama_jadwal}\" belum dikunci. DPA dibentuk dari anggaran yang sudah ditetapkan & dikunci (menu Penetapan Anggaran).");
            }
            if ($j->tahap?->modul !== 'ANGGARAN') {
                throw new AturanBisnisException("Jadwal \"{$j->nama_jadwal}\" bukan tahap penganggaran (APBD murni/pergeseran/perubahan); tidak memiliki DPA.");
            }

            $nomor = $this->pembuatNomor($j);
            $hasil = ['belanja' => 0, 'pendapatan' => 0, 'pembiayaan' => 0];

            foreach ($this->subKegBelum($j)->get(['id', 'id_unit']) as $s) {
                $dpa = $this->buatDpa($j, (int) $s->id_unit, 'belanja', $nomor, $s->id);
                DB::table('dpa_rincian')->insertUsing(
                    ['id_dpa', 'id_rincian_asal', 'id_rincian_akar', 'id_sumberdana_subkeg', 'id_akun', 'id_satuan', 'uraian', 'spesifikasi',
                        'volume_total', 'harga_satuan', 'ppn_persen', 'total_harga', 'urutan', 'created_at', 'updated_at'],
                    $this->rincianAktif($s->id)->selectRaw('?, r.id, COALESCE(r.id_rincian_akar, r.id), r.id_sumberdana_subkeg, r.id_akun, r.id_satuan,
                        r.nama_komponen, r.spesifikasi_komponen, r.volume_total, r.harga_satuan, r.ppn_persen, r.total_harga,
                        ROW_NUMBER() OVER (ORDER BY k.urutan, k.id, r.urutan, r.id), NOW(), NOW()', [$dpa->id]),
                );
                $this->hitungTotal($dpa);
                $hasil['belanja']++;
            }

            foreach (['pendapatan', 'pembiayaan'] as $jenis) {
                $kolom = "id_rka_$jenis";
                foreach ($this->unitBelum($j, $jenis)->pluck('id_unit') as $idUnit) {
                    $dpa = $this->buatDpa($j, (int) $idUnit, $jenis, $nomor);
                    DB::table('dpa_rincian')->insertUsing(
                        ['id_dpa', $kolom, 'id_akun', 'uraian', 'spesifikasi', 'volume_total', 'harga_satuan', 'total_harga', 'urutan', 'created_at', 'updated_at'],
                        DB::table("rka_$jenis as r")->join('akun as a', 'a.id', '=', 'r.id_akun')
                            ->where('r.id_jadwal', $j->id)->where('r.id_unit', $idUnit)->where('r.status', 'dikunci')->whereNull('r.deleted_at')
                            ->selectRaw('?, r.id, r.id_akun, r.uraian, r.keterangan, 1, r.nilai, r.nilai, ROW_NUMBER() OVER (ORDER BY a.kode_akun, r.id), NOW(), NOW()', [$dpa->id]),
                    );
                    $this->hitungTotal($dpa);
                    $hasil[$jenis]++;
                }
            }

            if (array_sum($hasil) === 0) {
                throw new AturanBisnisException("Semua dokumen anggaran jadwal \"{$j->nama_jadwal}\" sudah memiliki DPA.");
            }

            return $hasil;
        });
    }

    /**
     * Cek DPA = APBD per jenis: nilai anggaran dikunci vs Σ DPA jadwal, dan jumlah dokumen yang belum ber-DPA.
     *
     * @return array<string, array{apbd: string, dpa: string, selisih: string, belum: int}>
     */
    public function cekApbd(Jadwal $j): array
    {
        $apbd = [
            'belanja' => $this->rincianJadwal($j)->sum('r.total_harga'),
            'pendapatan' => DB::table('rka_pendapatan')->where('id_jadwal', $j->id)->where('status', 'dikunci')->whereNull('deleted_at')->sum('nilai'),
            'pembiayaan' => DB::table('rka_pembiayaan')->where('id_jadwal', $j->id)->where('status', 'dikunci')->whereNull('deleted_at')->sum('nilai'),
        ];
        $dpa = Dpa::query()->where('id_jadwal', $j->id)->groupBy('jenis')->selectRaw('jenis, SUM(total_anggaran) AS total')->pluck('total', 'jenis');
        $belum = $this->belumDibentuk($j);

        return collect(self::JENIS)->mapWithKeys(function ($_, $jenis) use ($apbd, $dpa, $belum) {
            $a = bcadd((string) $apbd[$jenis], '0', 2);
            $d = bcadd((string) ($dpa[$jenis] ?? '0'), '0', 2);

            return [$jenis => ['apbd' => $a, 'dpa' => $d, 'selisih' => bcsub($a, $d, 2), 'belum' => $belum[$jenis]]];
        })->all();
    }

    /** Jumlah DPA jadwal per status. @return array<string, int> */
    public function jumlahStatus(Jadwal $j): array
    {
        return Dpa::query()->where('id_jadwal', $j->id)->groupBy('status')->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)->all();
    }

    // ------------------------------------------------------------------ alur status

    public function jalankan(Dpa $dpa, string $aksi, ?string $alasan = null): Dpa
    {
        if (! in_array($aksi, self::AKSI, true)) {
            abort(404);
        }

        return $this->workflow->jalankan($dpa, $aksi, $alasan, function (Dpa $d) use ($aksi) {
            if ($aksi === 'sahkan') {
                $this->isiPengesah($d);
            }
        });
    }

    /**
     * Jalankan satu aksi pada semua DPA TA berjalan (dalam cakupan) yang berstatus asal aksi itu.
     * Dokumen yang gagal dilewati; alasan pertama dilaporkan.
     *
     * @return array{diproses: int, dilewati: int, alasan: ?string}
     */
    public function massal(string $aksi, ?int $idJadwal = null): array
    {
        $dari = self::MASSAL[$aksi] ?? abort(404);
        $aturan = $this->workflow->definisi('dpa')['aksi'][$aksi];
        if (! auth()->user()->canAny((array) $aturan['permission'])) {
            throw new AturanBisnisException('Anda tidak memiliki hak untuk aksi ini.');
        }

        $hasil = ['diproses' => 0, 'dilewati' => 0, 'alasan' => null];
        foreach ($this->query(['jadwal' => $idJadwal, 'status' => $dari])->get() as $dpa) {
            try {
                $this->jalankan($dpa, $aksi);
                $hasil['diproses']++;
            } catch (AturanBisnisException $e) {
                $hasil['dilewati']++;
                $hasil['alasan'] ??= $e->getMessage();
            }
        }

        return $hasil;
    }

    /** Aksi baris yang tersedia bagi user (status & permission). */
    public function aksiTersedia(Dpa $dpa): array
    {
        return array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($dpa)));
    }

    // ------------------------------------------------------------------ bantuan

    /** Snapshot penandatangan pengesahan: PPKD aktif pada tanggal pengesahan. */
    private function isiPengesah(Dpa $d): void
    {
        $ppkd = $this->pejabat->penandatangan('PPKD', null, (int) $d->tahun_anggaran)
            ?? throw new AturanBisnisException('PPKD belum ditetapkan untuk TA '.$d->tahun_anggaran.'. Tetapkan di menu Pengaturan → Pejabat Pengelola Keuangan.');
        $profil = $ppkd->pegawai->pegawaiProfil;

        $d->forceFill([
            'tanggal' => $d->tanggal ?? now()->toDateString(),
            'ttd_nama' => $profil->nama,
            'ttd_nip' => $profil->nip,
            'ttd_jabatan' => $ppkd->jabatan->nama_jabatan,
            'ttd_tanggal' => now()->toDateString(),
        ]);
    }

    private function buatDpa(Jadwal $j, int $idUnit, string $jenis, \Closure $nomor, ?int $idSubKegBl = null): Dpa
    {
        $dpa = Dpa::query()->create([
            'id_jadwal' => $j->id, 'tahun_anggaran' => $j->tahun_anggaran, 'id_unit' => $idUnit,
            'id_sub_keg_bl' => $idSubKegBl, 'jenis' => $jenis, 'nomor_dpa' => $nomor($idUnit),
        ]);
        $dpa->forceFill(['status' => 'draft']);

        return $dpa;
    }

    private function hitungTotal(Dpa $dpa): void
    {
        $dpa->forceFill(['total_anggaran' => bcadd((string) $dpa->rincian()->sum('total_harga'), '0', 2)])->saveQuietly();
    }

    /**
     * Nomor DPA mengikuti acuan BPKAD: DPA/A.1/<kode SKPD>/<versi>/<tahun> (DPPA untuk tahap PERUBAHAN).
     * Versi = urutan jadwal anggaran dikunci di TA itu (murni = 01). Satu nomor per SKPD per jadwal.
     *
     * @return \Closure(int): string id unit → nomor
     */
    private function pembuatNomor(Jadwal $j): \Closure
    {
        $versi = Jadwal::query()->where('tahun_anggaran', $j->tahun_anggaran)->where('status', 'dikunci')
            ->whereHas('tahap', fn ($q) => $q->where('modul', 'ANGGARAN'))
            ->where(fn ($q) => $q->where('waktu_mulai', '<', $j->waktu_mulai)->orWhere(fn ($w) => $w->where('waktu_mulai', $j->waktu_mulai)->where('id', '<=', $j->id)))
            ->count();
        $awalan = $j->tahap?->kode === 'PERUBAHAN' ? 'DPPA' : 'DPA';
        $kode = [];

        return function (int $idUnit) use (&$kode, $awalan, $versi, $j) {
            $kode[$idUnit] ??= (function () use ($idUnit) {
                $unit = Unit::query()->with('induk')->findOrFail($idUnit);

                return ($unit->induk ?? $unit)->kode_unit;
            })();

            return sprintf('%s/A.1/%s/%02d/%d', $awalan, $kode[$idUnit], max($versi, 1), $j->tahun_anggaran);
        };
    }

    /** Sub kegiatan dikunci pada jadwal yang belum memiliki DPA belanja. */
    private function subKegBelum(Jadwal $j): \Illuminate\Database\Query\Builder
    {
        return DB::table('sub_keg_bl as s')->where('s.id_jadwal', $j->id)->where('s.status', 'dikunci')->whereNull('s.deleted_at')
            ->whereNotExists(fn ($q) => $q->from('dpa')->whereColumn('dpa.id_sub_keg_bl', 's.id')->where('dpa.jenis', 'belanja')->whereNull('dpa.deleted_at'))
            ->select('s.id', 's.id_unit');
    }

    /** Unit yang punya RKA pendapatan/pembiayaan dikunci pada jadwal tetapi belum memiliki DPA jenis itu. */
    private function unitBelum(Jadwal $j, string $jenis): \Illuminate\Database\Query\Builder
    {
        return DB::table("rka_$jenis as r")->where('r.id_jadwal', $j->id)->where('r.status', 'dikunci')->whereNull('r.deleted_at')
            ->whereNotExists(fn ($q) => $q->from('dpa')->whereColumn('dpa.id_unit', 'r.id_unit')->where('dpa.id_jadwal', $j->id)
                ->where('dpa.jenis', $jenis)->whereNull('dpa.deleted_at'))
            ->distinct()->select('r.id_unit');
    }

    private function rincianAktif(int $idSubKegBl): \Illuminate\Database\Query\Builder
    {
        return DB::table('rka_rincian as r')->join('rka_kelompok as k', 'k.id', '=', 'r.id_kelompok')
            ->where('k.id_sub_keg_bl', $idSubKegBl)->where('r.is_aktif', true)->whereNull('r.deleted_at')->whereNull('k.deleted_at');
    }

    /** Rincian aktif semua sub kegiatan dikunci pada jadwal. */
    private function rincianJadwal(Jadwal $j): \Illuminate\Database\Query\Builder
    {
        return DB::table('rka_rincian as r')->join('rka_kelompok as k', 'k.id', '=', 'r.id_kelompok')
            ->join('sub_keg_bl as s', 's.id', '=', 'k.id_sub_keg_bl')
            ->where('s.id_jadwal', $j->id)->where('s.status', 'dikunci')->whereNull('s.deleted_at')
            ->where('r.is_aktif', true)->whereNull('r.deleted_at')->whereNull('k.deleted_at');
    }
}
