<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penatausahaan\Kontrak;
use App\Models\Penatausahaan\PihakKetiga;
use App\Models\Penatausahaan\Spj;
use App\Models\Penatausahaan\Spp;
use App\Models\Spd\Spd;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use App\Services\Spd\SpdService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12b: SPP (F01 daftar, F02 form, F04 verifikasi) — dibuat bendahara pengeluaran, diverifikasi PPK-SKPD.
 *
 * Header (semua jenis): unit dalam cakupan pada TA aktif, jadwal DPA aktif ada, tanggal dalam TA, SPD acuan = SPD sah
 * (diotorisasi/dikunci) SKPD induk unit yang diotorisasi paling lambat tanggal SPP. Unit & jenis terkunci setelah dibuat.
 *
 * Per jenis:
 *  - UP  : tanpa rincian; nilai diisi; Σ SPP UP unit (bukan dibatalkan) ≤ besaran UP; rekening bendahara aktif.
 *  - GU  : SPJ UP/GU disahkan PPK-SKPD milik unit yang belum dipakai SPP GU lain; nilai & rincian = SPJ (disalin
 *          otomatis); rekening bendahara aktif. Pagu tidak diperiksa lagi (sudah terserap lewat SPJ).
 *  - TU  : rincian dipilih dari DPA (F03), dibatasi sisa pagu & sisa SPD; rekening bendahara aktif.
 *  - LS  : rincian dari DPA (F03), dibatasi sisa pagu & sisa SPD; pihak ketiga aktif wajib; LS barang/jasa boleh merujuk
 *          kontrak unit (aktif) — pihak ketiga = pihak ketiga kontrak, rincian hanya sub kegiatan kontrak,
 *          Σ SPP kontrak ≤ nilai kontrak; potongan pajak (akun utang PFK 2.x level 6), Σ potongan < nilai SPP.
 *  - LS_PEMBIAYAAN (langkah 12h3): pengeluaran pembiayaan unit pemilik DPA pembiayaan (SKPKD); rincian per rekening 6.2
 *          DPA pembiayaan sah (satu baris per rekening) dibatasi sisa anggaran pembiayaan & sisa SPD pembiayaan (12h4);
 *          pihak ketiga wajib, dokumen dasar (jenis, nomor, tanggal) wajib, tanpa kontrak.
 *  nilai SPP = Σ rincian (selain UP).
 *
 * Alur (config/dokumen_workflow.php): draft/ditolak → ajukan (bendahara; nomor bila F17 'ajukan') → verifikasi →
 * setujui (PPK-SKPD, pisah tugas; nomor) | tolak (alasan) ; batal (alasan) selama belum ber-SPM.
 * Ajukan, verifikasi, setujui memeriksa ulang semua aturan (periksa()).
 */
class SppService extends MasterDataService
{
    public const STATUS = [
        'draft' => 'Draft', 'diajukan' => 'Diajukan', 'diverifikasi_ppk' => 'Diverifikasi PPK', 'ditolak' => 'Ditolak',
        'disetujui' => 'Disetujui', 'dibatalkan' => 'Dibatalkan',
    ];

    public const JENIS = [
        'UP' => 'UP', 'GU' => 'GU', 'TU' => 'TU', 'LS_GAJI' => 'LS Gaji & Tunjangan', 'LS_BARJAS' => 'LS Barang & Jasa', 'LS_LAINNYA' => 'LS Lainnya',
        'LS_PEMBIAYAAN' => 'LS Pembiayaan',
    ];

    public const JENIS_PAJAK = ['PPN' => 'PPN', 'PPh21' => 'PPh 21', 'PPh22' => 'PPh 22', 'PPh23' => 'PPh 23', 'PPh4_2' => 'PPh Pasal 4 (2)', 'lainnya' => 'Lainnya'];

    /** Rincian dipilih dari DPA lewat modal F03. */
    public const RINCIAN_DPA = ['TU', 'LS_GAJI', 'LS_BARJAS', 'LS_LAINNYA'];

    /** Dibayarkan ke rekening bendahara. */
    public const KAS_BENDAHARA = ['UP', 'GU', 'TU'];

    public const AKSI = ['ajukan', 'verifikasi', 'setujui', 'tolak', 'batal'];

    /** Pengeluaran pembiayaan (rincian rekening 6.2 DPA pembiayaan). */
    public const PEMBIAYAAN = 'LS_PEMBIAYAAN';

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly SisaPaguService $sisaPagu,
        private readonly RekeningSkpdService $rekening,
        private readonly BesaranUpService $besaranUp,
        private readonly RealisasiPembiayaanService $pembiayaan,
    ) {}

    protected function model(): string
    {
        return Spp::class;
    }

    public function kolomCari(): array
    {
        return ['spp.nomor_spp', 'spp.uraian', 'unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'spp.id';
    }

    public function query(array $filter = []): Builder
    {
        return Spp::query()->select('spp.*')
            ->join('unit', 'unit.id', '=', 'spp.id_unit')
            ->where('spp.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with(['unit', 'pihakKetiga'])
            ->withSum('potongan as total_potongan', 'nilai')
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('spp.jenis', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->whereIn('spp.status', $v === 'menunggu' ? ['diajukan', 'diverifikasi_ppk'] : [$v]))
            ->when($filter['bulan'] ?? null, fn ($q, $v) => $q->whereMonth('spp.tanggal_spp', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('spp.id_unit', $v));
    }

    public function cari(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    protected function queryHapus(): Builder
    {
        return $this->query();
    }

    public function label(Model $model): string
    {
        return ($model->nomor_spp ?: 'Draft #'.$model->id).' – SPP-'.(self::JENIS[$model->jenis] ?? $model->jenis);
    }

    public static function ls(string $jenis): bool
    {
        return in_array($jenis, SisaPaguService::JENIS_LS, true) || $jenis === self::PEMBIAYAAN;
    }

    // ------------------------------------------------------------------ header

    protected function siapkan(array $data, Model $model): array
    {
        /** @var Spp $model */
        if ($model->exists) {
            $this->workflow->pastikanBolehDiubah($model);
            $data['id_unit'] = $model->id_unit;
            $data['jenis'] = $model->jenis;
            $data['tahun_anggaran'] = $model->tahun_anggaran;
        } else {
            Unit::query()->where('tahun_anggaran', $this->tahun())->aksesUnit()->find($data['id_unit'] ?? 0)
                ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
            $data['tahun_anggaran'] = $this->tahun();
            $this->sisaPagu->jadwalDpaAktif($data['tahun_anggaran'])
                ?? throw new AturanBisnisException('Belum ada jadwal DPA aktif pada TA ini. SPP dibuat atas DPA aktif (menu Penjadwalan → Jadwal).');
        }

        $jenis = $data['jenis'];
        $idUnit = (int) $data['id_unit'];
        $tahun = (int) $data['tahun_anggaran'];
        $data['uraian'] = trim($data['uraian']);

        if ((int) substr((string) $data['tanggal_spp'], 0, 4) !== $tahun) {
            throw new AturanBisnisException("Tanggal SPP harus dalam TA $tahun.");
        }
        $this->spdAcuan($idUnit, $tahun, (int) ($data['id_spd'] ?? 0), (string) $data['tanggal_spp']);

        $data['id_rekening_skpd'] = null;
        if (in_array($jenis, self::KAS_BENDAHARA, true)) {
            $data['id_rekening_skpd'] = $this->rekening->aktif($idUnit, $tahun)?->id
                ?? throw new AturanBisnisException('Unit ini belum memiliki rekening bendahara aktif (menu Data Penatausahaan → Rekening SKPD).');
        }

        if (! self::ls($jenis)) {
            $data['id_pihak_ketiga'] = null;
            $data['id_kontrak'] = null;
        }
        if ($jenis !== 'GU') {
            $data['id_spj'] = null;
        }
        $this->siapkanDasar($data);
        if ($jenis === self::PEMBIAYAAN && $this->rekeningPembiayaan($idUnit, $tahun)->isEmpty()) {
            throw new AturanBisnisException('Unit ini tidak memiliki DPA pembiayaan dengan rekening pengeluaran (6.2) yang disahkan pada jadwal DPA aktif.');
        }

        match (true) {
            $jenis === 'UP' => $this->siapkanUp($data, $model),
            $jenis === 'GU' => $data['nilai_spp'] = $this->spjGu($idUnit, $tahun, (int) ($data['id_spj'] ?? 0), $model->id)->total_spj,
            default => $data['nilai_spp'] = $model->exists ? $this->totalRincian($model) : '0',
        };

        if (self::ls($jenis)) {
            $this->siapkanLs($data, $model);
        }

        return $data;
    }

    protected function setelahSimpan(Model $model, array $data): void
    {
        /** @var Spp $model */
        if ($model->jenis === 'GU') {
            $this->salinRincianSpj($model);
        }
    }

    protected function cekHapus(Model $model): void
    {
        /** @var Spp $model */
        if ($model->status !== 'draft' || filled($model->nomor_spp)) {
            throw new AturanBisnisException('Hanya SPP draft yang belum bernomor yang dapat dihapus; selainnya dibatalkan.');
        }
    }

    private function siapkanUp(array &$data, Spp $model): void
    {
        if (! isset($data['nilai_spp']) || bccomp((string) $data['nilai_spp'], '0', 2) <= 0) {
            throw new AturanBisnisException('Nilai SPP UP wajib diisi.');
        }
        $this->cekUp((int) $data['id_unit'], (int) $data['tahun_anggaran'], (string) $data['nilai_spp'], $model->id);
    }

    /** Dokumen dasar: wajib untuk LS_PEMBIAYAAN, dikosongkan untuk jenis lain. */
    private function siapkanDasar(array &$data): void
    {
        if ($data['jenis'] !== self::PEMBIAYAAN) {
            $data['dasar_jenis'] = $data['dasar_nomor'] = $data['dasar_tanggal'] = null;

            return;
        }
        foreach (['dasar_jenis', 'dasar_nomor'] as $k) {
            $data[$k] = trim((string) ($data[$k] ?? ''));
        }
        if ($data['dasar_jenis'] === '' || $data['dasar_nomor'] === '' || empty($data['dasar_tanggal'])) {
            throw new AturanBisnisException('Dokumen dasar (jenis, nomor, tanggal) wajib diisi untuk SPP LS Pembiayaan.');
        }
        if ((string) $data['dasar_tanggal'] > (string) $data['tanggal_spp']) {
            throw new AturanBisnisException('Tanggal dokumen dasar tidak boleh setelah tanggal SPP.');
        }
    }

    /**
     * Posisi rekening pengeluaran pembiayaan (6.2) unit, diindeks id_dpa_rincian, dengan bentuk baris seperti
     * SisaPaguService::rincian() agar halaman rincian SPP dapat memakainya.
     */
    public function rekeningPembiayaan(int $idUnit, int $tahun, ?int $kecualiSpp = null): \Illuminate\Support\Collection
    {
        return $this->pembiayaan->rekening(['tahun' => $tahun, 'unit' => [$idUnit], 'kelompok' => '6.2', 'kecuali_spp' => $kecualiSpp])
            ->mapWithKeys(fn ($r) => [$r['id_dpa_rincian'] => [
                'id' => $r['id_dpa_rincian'], 'id_akun' => $r['id_akun'], 'id_rincian_akar' => null,
                'kode_sub_kegiatan' => 'Pembiayaan', 'nama_sub_kegiatan' => 'Pengeluaran pembiayaan',
                'kode_akun' => $r['kode_akun'], 'nama_akun' => $r['nama_akun'], 'uraian' => $r['uraian'],
                'pagu' => $r['anggaran'], 'realisasi' => $r['realisasi'], 'outstanding' => $r['proses'], 'sisa' => $r['sisa'], 'tersedia' => $r['tersedia'],
                'spd' => $r['spd'], 'sisa_spd' => $r['sisa_spd'],
            ]]);
    }

    /** @param  array<int, string>  $nilai  id_dpa_rincian => nilai @return list<string> */
    private function periksaPembiayaan(Spp $spp, array $nilai): array
    {
        $posisi = $this->rekeningPembiayaan($spp->id_unit, (int) $spp->tahun_anggaran, $spp->id);
        $m = [];
        foreach ($nilai as $id => $v) {
            $r = $posisi->get((int) $id);
            if ($r === null) {
                $m[] = "Rincian DPA #$id bukan rekening pengeluaran pembiayaan (6.2) DPA pembiayaan sah unit ini.";
            } elseif (bccomp((string) $v, $r['sisa'], 2) > 0) {
                $m[] = "{$r['kode_akun']} {$r['nama_akun']}: nilai Rp {$this->rupiah((string) $v)} melebihi sisa anggaran pembiayaan Rp {$this->rupiah($r['sisa'])}.";
            } elseif (bccomp((string) $v, $r['sisa_spd'], 2) > 0) {
                $m[] = "{$r['kode_akun']} {$r['nama_akun']}: nilai Rp {$this->rupiah((string) $v)} melebihi sisa SPD Rp {$this->rupiah($r['sisa_spd'])}"
                    ." (SPD kumulatif Rp {$this->rupiah($r['spd'])}).";
            }
        }

        return $m;
    }

    private function siapkanLs(array &$data, Spp $model): void
    {
        if ($data['jenis'] !== 'LS_BARJAS') {
            $data['id_kontrak'] = null;
        }
        if (! empty($data['id_kontrak'])) {
            $kontrak = $this->kontrak((int) $data['id_unit'], (int) $data['tahun_anggaran'], (int) $data['id_kontrak']);
            if (! empty($data['id_pihak_ketiga']) && (int) $data['id_pihak_ketiga'] !== (int) $kontrak->id_pihak_ketiga) {
                throw new AturanBisnisException("Pihak ketiga harus sama dengan pihak ketiga kontrak ({$kontrak->pihakKetiga->nama}).");
            }
            $data['id_pihak_ketiga'] = $kontrak->id_pihak_ketiga;
        }
        if (empty($data['id_pihak_ketiga'])) {
            throw new AturanBisnisException('Pihak ketiga wajib diisi untuk SPP LS.');
        }
        if (! $model->exists || (int) $data['id_pihak_ketiga'] !== (int) $model->id_pihak_ketiga) {
            PihakKetiga::query()->where('active', true)->find($data['id_pihak_ketiga'])
                ?? throw new AturanBisnisException('Pihak ketiga tidak ditemukan atau sudah nonaktif.');
        }
    }

    // ------------------------------------------------------------------ rincian & potongan

    /**
     * Ganti seluruh rincian (TU/LS). $baris: [{id_dpa_rincian, nilai, uraian?}]. Dibatasi sisa pagu & sisa SPD.
     */
    public function simpanRincian(Spp $spp, array $baris): void
    {
        $this->workflow->pastikanBolehDiubah($spp);
        if (! in_array($spp->jenis, self::RINCIAN_DPA, true) && $spp->jenis !== self::PEMBIAYAAN) {
            throw new AturanBisnisException('Rincian SPP '.self::JENIS[$spp->jenis].' tidak diisi manual.');
        }

        $nilai = [];
        foreach ($baris as $b) {
            $id = (int) $b['id_dpa_rincian'];
            if (isset($nilai[$id])) {
                throw new AturanBisnisException('Satu rincian DPA hanya boleh muncul sekali dalam SPP.');
            }
            $nilai[$id] = bcadd((string) $b['nilai'], '0', 2);
        }

        DB::transaction(function () use ($spp, $baris, $nilai) {
            Spp::query()->whereKey($spp->id)->lockForUpdate()->first();
            if ($spp->jenis === self::PEMBIAYAAN) {
                $posisi = $this->rekeningPembiayaan($spp->id_unit, (int) $spp->tahun_anggaran, $spp->id);
                if ($m = $this->periksaPembiayaan($spp, $nilai)) {
                    throw new AturanBisnisException($m[0].(count($m) > 1 ? ' (dan '.(count($m) - 1).' masalah lain)' : ''));
                }
            } else {
                $posisi = $this->sisaPagu->rincian($spp->id_unit, ['tahun' => $spp->tahun_anggaran, 'kecuali_spp' => $spp->id]);
                $this->sisaPagu->pastikan($spp->id_unit, $nilai, ['tahun' => $spp->tahun_anggaran, 'kecuali_spp' => $spp->id]);
            }
            if ($spp->id_kontrak) {
                $this->cekRincianKontrak($spp->kontrak, array_keys($nilai), $posisi);
            }

            $spp->rincian()->delete();
            foreach ($baris as $b) {
                $p = $posisi->get((int) $b['id_dpa_rincian']);
                $spp->rincian()->create([
                    'id_dpa_rincian' => $p['id'], 'id_akun' => $p['id_akun'], 'id_rincian_akar' => $p['id_rincian_akar'],
                    'uraian' => trim((string) ($b['uraian'] ?? '')) ?: $p['uraian'], 'nilai' => $nilai[$p['id']],
                ]);
            }
            $total = array_reduce($nilai, fn ($c, $v) => bcadd($c, $v, 2), '0');
            $this->cekPotongan($total, (string) ($spp->potongan()->sum('nilai') ?: '0'));
            $spp->forceFill(['nilai_spp' => $total])->save();
        });
    }

    /** Ganti seluruh potongan pajak (LS). $baris: [{jenis_pajak, id_akun_potongan, uraian?, nilai, kode_billing?}]. */
    public function simpanPotongan(Spp $spp, array $baris): void
    {
        $this->workflow->pastikanBolehDiubah($spp);
        if (! self::ls($spp->jenis)) {
            throw new AturanBisnisException('Potongan pajak hanya untuk SPP LS.');
        }

        $akun = $this->akunPotongan($spp->tahun_anggaran)->pluck('id')->flip();
        $total = '0';
        foreach ($baris as $b) {
            if (! isset($akun[(int) $b['id_akun_potongan']])) {
                throw new AturanBisnisException('Akun potongan harus akun utang PFK (kode 2.1.01…) level 6 pada TA ini.');
            }
            $total = bcadd($total, (string) $b['nilai'], 2);
        }
        $this->cekPotongan((string) $spp->nilai_spp, $total);

        DB::transaction(function () use ($spp, $baris) {
            $spp->potongan()->delete();
            foreach ($baris as $b) {
                $spp->potongan()->create([
                    'jenis_pajak' => $b['jenis_pajak'], 'id_akun_potongan' => $b['id_akun_potongan'], 'uraian' => $b['uraian'] ?? null,
                    'nilai' => $b['nilai'], 'kode_billing' => $b['kode_billing'] ?? null,
                ]);
            }
        });
    }

    /** Akun potongan: utang PFK (2.1.01…) level 6 aktif pada TA. */
    public function akunPotongan(int $tahun): \Illuminate\Support\Collection
    {
        return DB::table('akun')->where('tahun_anggaran', $tahun)->where('level', 6)->where('kode_akun', 'like', '2.1.01.%')
            ->where('active', true)->orderBy('kode_akun')->get(['id', 'kode_akun', 'nama_akun']);
    }

    // ------------------------------------------------------------------ alur

    public function jalankan(Spp $spp, string $aksi, ?string $alasan = null): Spp
    {
        if (! in_array($aksi, self::AKSI, true)) {
            abort(404);
        }

        return $this->workflow->jalankan($spp, $aksi, $alasan, function (Spp $d) use ($aksi) {
            if (in_array($aksi, ['ajukan', 'verifikasi', 'setujui'], true) && $masalah = $this->periksa($d)) {
                $kata = ['ajukan' => 'diajukan', 'verifikasi' => 'diverifikasi', 'setujui' => 'disetujui'][$aksi];
                throw new AturanBisnisException("SPP belum dapat $kata: ".$masalah[0]);
            }
            if ($aksi === 'batal' && $d->spmAktif()->exists()) {
                throw new AturanBisnisException('SPP sudah dibuatkan SPM; batalkan SPM-nya terlebih dahulu.');
            }
        });
    }

    public function aksiTersedia(Spp $spp): array
    {
        return array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($spp)));
    }

    /**
     * Seluruh aturan SPP untuk ajukan/verifikasi/setujui (juga ditampilkan di halaman rincian).
     *
     * @return list<string>
     */
    public function periksa(Spp $spp): array
    {
        $m = [];
        $tahun = (int) $spp->tahun_anggaran;
        $coba = function (\Closure $f) use (&$m) {
            try {
                $f();
            } catch (AturanBisnisException $e) {
                $m[] = $e->getMessage();
            }
        };

        if ($this->sisaPagu->jadwalDpaAktif($tahun) === null) {
            $m[] = 'Belum ada jadwal DPA aktif pada TA ini.';
        }
        if (bccomp((string) $spp->nilai_spp, '0', 2) <= 0) {
            $m[] = 'Nilai SPP masih nol.';
        }
        $coba(fn () => $this->spdAcuan($spp->id_unit, $tahun, (int) $spp->id_spd, $spp->tanggal_spp->toDateString()));

        if (in_array($spp->jenis, self::KAS_BENDAHARA, true) && $this->rekening->aktif($spp->id_unit, $tahun)?->id !== $spp->id_rekening_skpd) {
            $m[] = 'Rekening bendahara pada SPP bukan rekening aktif unit; simpan ulang header SPP.';
        }

        $rincian = $spp->rincian()->get();
        $total = (string) ($rincian->sum('nilai') ?: '0');

        if ($spp->jenis === 'UP') {
            $coba(fn () => $this->cekUp($spp->id_unit, $tahun, (string) $spp->nilai_spp, $spp->id));
        } else {
            if ($rincian->isEmpty()) {
                $m[] = 'Rincian SPP belum diisi.';
            } elseif (bccomp($total, (string) $spp->nilai_spp, 2) !== 0) {
                $m[] = 'Σ rincian (Rp '.$this->rupiah($total).') tidak sama dengan nilai SPP (Rp '.$this->rupiah((string) $spp->nilai_spp).').';
            }
        }

        if ($spp->jenis === 'GU') {
            $coba(function () use ($spp, $tahun) {
                $spj = $this->spjGu($spp->id_unit, $tahun, (int) $spp->id_spj, $spp->id);
                if (bccomp((string) $spj->total_spj, (string) $spp->nilai_spp, 2) !== 0) {
                    throw new AturanBisnisException('Nilai SPP GU tidak sama dengan total SPJ acuan; simpan ulang header SPP.');
                }
            });
        }

        if (in_array($spp->jenis, self::RINCIAN_DPA, true) && $rincian->isNotEmpty()) {
            $nilai = $rincian->groupBy('id_dpa_rincian')->map(fn ($g) => (string) $g->sum('nilai'))->all();
            array_push($m, ...$this->sisaPagu->periksa($spp->id_unit, $nilai, ['tahun' => $tahun, 'kecuali_spp' => $spp->id]));
            if ($spp->id_kontrak) {
                $coba(function () use ($spp, $tahun, $nilai) {
                    $kontrak = $this->kontrak($spp->id_unit, $tahun, (int) $spp->id_kontrak);
                    $this->cekRincianKontrak($kontrak, array_keys($nilai),
                        $this->sisaPagu->rincian($spp->id_unit, ['tahun' => $tahun, 'kecuali_spp' => $spp->id]));
                    $this->cekNilaiKontrak($kontrak, (string) $spp->nilai_spp, $spp->id);
                });
            }
        }

        if ($spp->jenis === self::PEMBIAYAAN) {
            if ($rincian->isNotEmpty()) {
                array_push($m, ...$this->periksaPembiayaan($spp, $rincian->groupBy('id_dpa_rincian')->map(fn ($g) => (string) $g->sum('nilai'))->all()));
            }
            if (blank($spp->dasar_jenis) || blank($spp->dasar_nomor) || $spp->dasar_tanggal === null) {
                $m[] = 'Dokumen dasar (jenis, nomor, tanggal) wajib diisi untuk SPP LS Pembiayaan.';
            }
        }

        if (self::ls($spp->jenis)) {
            if (! PihakKetiga::query()->where('active', true)->whereKey($spp->id_pihak_ketiga)->exists()) {
                $m[] = 'Pihak ketiga tidak ditemukan atau sudah nonaktif.';
            }
            $coba(fn () => $this->cekPotongan((string) $spp->nilai_spp, (string) ($spp->potongan()->sum('nilai') ?: '0')));
        }

        return $m;
    }

    // ------------------------------------------------------------------ pilihan form

    /** SPD sah SKPD induk unit (pilihan SPD acuan). */
    public function opsiSpd(int $idUnit): \Illuminate\Support\Collection
    {
        $unit = Unit::query()->aksesUnit()->find($idUnit);
        if ($unit === null) {
            return collect();
        }

        return Spd::query()->where('tahun_anggaran', $unit->tahun_anggaran)->where('id_unit', $unit->id_induk ?? $unit->id)
            ->whereIn('status', SpdService::STATUS_SAH)->orderByDesc('tanggal_otorisasi')->orderByDesc('id')
            ->get()->map(fn (Spd $s) => ['id' => $s->id, 'text' => $s->nomor_spd.' ('.$s->tanggal_otorisasi?->format('d-m-Y').')']);
    }

    /** SPJ UP/GU disahkan milik unit yang belum dipakai SPP GU lain (pilihan SPP GU). */
    public function opsiSpj(int $idUnit, ?int $kecualiSpp = null): \Illuminate\Support\Collection
    {
        $unit = Unit::query()->aksesUnit()->find($idUnit);
        if ($unit === null) {
            return collect();
        }

        return $this->querySpjGu($unit->id, $unit->tahun_anggaran, $kecualiSpp)->orderByDesc('tanggal_pengesahan')->get()
            ->map(fn (Spj $s) => ['id' => $s->id, 'text' => ($s->nomor_spj ?: 'SPJ #'.$s->id).' · '.$s->periode_awal->format('d-m-Y').' s.d. '
                .$s->periode_akhir->format('d-m-Y').' · Rp '.$this->rupiah((string) $s->total_spj)]);
    }

    // ------------------------------------------------------------------ aturan bersama

    private function spdAcuan(int $idUnit, int $tahun, int $idSpd, string $tanggal): Spd
    {
        $unit = Unit::query()->find($idUnit);
        $spd = Spd::query()->where('tahun_anggaran', $tahun)->where('id_unit', $unit->id_induk ?? $unit->id)->whereIn('status', SpdService::STATUS_SAH)->find($idSpd)
            ?? throw new AturanBisnisException('SPD acuan harus SPD SKPD ini yang sudah diotorisasi BUD (dan belum dibatalkan).');
        if ($spd->tanggal_otorisasi && $spd->tanggal_otorisasi->toDateString() > $tanggal) {
            throw new AturanBisnisException('Tanggal SPP tidak boleh sebelum tanggal otorisasi SPD acuan ('.$spd->tanggal_otorisasi->format('d-m-Y').').');
        }

        return $spd;
    }

    private function cekUp(int $idUnit, int $tahun, string $nilai, ?int $kecuali): void
    {
        $besaran = $this->besaranUp->untuk($idUnit, $tahun)
            ?? throw new AturanBisnisException('Besaran UP unit ini belum ditetapkan (menu Data Penatausahaan → Besaran UP).');
        $lain = (string) (Spp::query()->where('tahun_anggaran', $tahun)->where('id_unit', $idUnit)->where('jenis', 'UP')
            ->where('status', '!=', 'dibatalkan')->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))->sum('nilai_spp') ?: '0');
        $total = bcadd($lain, $nilai, 2);
        if (bccomp($total, (string) $besaran->besaran_up, 2) > 0) {
            throw new AturanBisnisException('Σ SPP UP (Rp '.$this->rupiah($total).') melebihi besaran UP Rp '.$this->rupiah((string) $besaran->besaran_up)
                .(bccomp($lain, '0', 2) > 0 ? ' (SPP UP lain Rp '.$this->rupiah($lain).').' : '.'));
        }
    }

    private function querySpjGu(int $idUnit, int $tahun, ?int $kecualiSpp): Builder
    {
        $dipakai = Spp::query()->select('id_spj')->whereNotNull('id_spj')->where('status', '!=', 'dibatalkan')
            ->when($kecualiSpp, fn ($q) => $q->whereKeyNot($kecualiSpp));

        return Spj::query()->where('tahun_anggaran', $tahun)->where('id_unit', $idUnit)->where('jenis', 'UP_GU')
            ->where('status', 'disahkan_ppk')->whereNotIn('id', $dipakai);
    }

    private function spjGu(int $idUnit, int $tahun, int $idSpj, ?int $kecualiSpp): Spj
    {
        return $this->querySpjGu($idUnit, $tahun, $kecualiSpp)->find($idSpj)
            ?? throw new AturanBisnisException('SPJ acuan harus SPJ UP/GU unit ini yang sudah disahkan PPK-SKPD dan belum dipakai SPP GU lain.');
    }

    /** Rincian SPP GU = rincian SPJ acuan, dijumlah per rincian DPA. */
    private function salinRincianSpj(Spp $spp): void
    {
        $spp->rincian()->delete();
        DB::table('spj_rincian')->where('id_spj', $spp->id_spj)
            ->groupBy('id_dpa_rincian', 'id_akun', 'id_rincian_akar')
            ->selectRaw('id_dpa_rincian, id_akun, id_rincian_akar, SUM(nilai) AS nilai, COUNT(*) AS bukti')
            ->get()->each(fn ($r) => $spp->rincian()->create([
                'id_dpa_rincian' => $r->id_dpa_rincian, 'id_akun' => $r->id_akun, 'id_rincian_akar' => $r->id_rincian_akar,
                'uraian' => "Penggantian {$r->bukti} bukti SPJ", 'nilai' => $r->nilai,
            ]));
    }

    private function kontrak(int $idUnit, int $tahun, int $idKontrak): Kontrak
    {
        return Kontrak::query()->with('pihakKetiga')->where('tahun_anggaran', $tahun)->where('id_unit', $idUnit)->where('status', 'aktif')->find($idKontrak)
            ?? throw new AturanBisnisException('Kontrak harus kontrak aktif milik unit ini pada TA berjalan.');
    }

    /** @param  \Illuminate\Support\Collection<int, array>  $posisi */
    private function cekRincianKontrak(Kontrak $kontrak, array $idRincian, \Illuminate\Support\Collection $posisi): void
    {
        foreach ($idRincian as $id) {
            $p = $posisi->get((int) $id);
            if ($p && $p['id_sub_kegiatan'] !== (int) $kontrak->id_sub_kegiatan) {
                throw new AturanBisnisException("Rincian {$p['kode_sub_kegiatan']} · {$p['kode_akun']} bukan sub kegiatan kontrak {$kontrak->nomor_kontrak}.");
            }
        }
    }

    private function cekNilaiKontrak(Kontrak $kontrak, string $nilai, int $kecuali): void
    {
        $lain = (string) (Spp::query()->where('id_kontrak', $kontrak->id)->where('status', '!=', 'dibatalkan')->whereKeyNot($kecuali)->sum('nilai_spp') ?: '0');
        $total = bcadd($lain, $nilai, 2);
        if (bccomp($total, (string) $kontrak->nilai_kontrak, 2) > 0) {
            throw new AturanBisnisException("Σ SPP atas kontrak {$kontrak->nomor_kontrak} (Rp {$this->rupiah($total)}) melebihi nilai kontrak Rp {$this->rupiah((string) $kontrak->nilai_kontrak)}.");
        }
    }

    private function cekPotongan(string $nilai, string $potongan): void
    {
        if (bccomp($potongan, '0', 2) > 0 && bccomp($potongan, $nilai, 2) >= 0) {
            throw new AturanBisnisException('Σ potongan (Rp '.$this->rupiah($potongan).') harus lebih kecil dari nilai SPP (Rp '.$this->rupiah($nilai).').');
        }
    }

    private function totalRincian(Spp $spp): string
    {
        return (string) ($spp->rincian()->sum('nilai') ?: '0');
    }

    private function rupiah(string $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
