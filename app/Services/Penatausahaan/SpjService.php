<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penatausahaan\PihakKetiga;
use App\Models\Penatausahaan\Spj;
use App\Models\Sistem\ApprovalLog;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12e: SPJ (F09 daftar, F10 form bukti, F11 pengesahan) — dibuat bendahara pengeluaran, disahkan PPK-SKPD.
 *
 * Header: unit dalam cakupan pada TA aktif, jadwal DPA aktif ada, jenis UP/GU atau TU, periode dalam TA (awal ≤ akhir).
 * Unit & jenis terkunci setelah dibuat; periode tidak boleh dipersempit hingga ada bukti di luar periode.
 *
 * Bukti (spj_rincian): per bukti satu rincian DPA belanja sah unit pada jadwal DPA aktif (boleh banyak bukti per
 * rincian), tanggal bukti dalam periode, nomor & uraian wajib, pihak ketiga opsional (aktif), nilai > 0.
 * Σ bukti per rincian ≤ sisa pagu (SisaPaguService, cek_spd false sesuai langkah 12a). total_spj = Σ bukti.
 *
 * Kas bendahara (uang yang dipertanggungjawabkan harus sudah diterima bendahara):
 *  - UP/GU: Σ SPJ UP/GU unit yang belum diganti (belum dirujuk SPP GU yang SP2D-nya terbit/cair) ≤ Σ SP2D UP sah unit.
 *           Kas UP berputar: tiap SP2D GU mengganti persis nilai SPJ-nya, jadi plafonnya tetap Σ SP2D UP.
 *  - TU   : Σ SPJ TU unit ≤ Σ SP2D TU sah unit.
 *  Setoran sisa UP/TU ke RKUD (STS SISA_UP / SISA_TU bukan dibatalkan, langkah 12g4) ikut mengurangi kas.
 *
 * Alur (config/dokumen_workflow.php): draft/ditolak → ajukan (bendahara; nomor bila F17 'ajukan') → sahkan (PPK-SKPD,
 * pisah tugas; nomor; tanggal_pengesahan = hari ini) | tolak (alasan, di approval_log) → perbaiki & ajukan ulang.
 * Ajukan & sahkan memeriksa ulang seluruh aturan. SPJ disahkan = realisasi UP/GU/TU (SisaPaguService) dan, untuk
 * UP/GU, dasar SPP GU. Hapus hanya draft tanpa nomor.
 */
class SpjService extends MasterDataService
{
    public const STATUS = ['draft' => 'Draft', 'diajukan' => 'Diajukan', 'disahkan_ppk' => 'Disahkan PPK', 'ditolak' => 'Ditolak'];

    public const JENIS = ['UP_GU' => 'UP/GU', 'TU' => 'TU'];

    public const AKSI = ['ajukan', 'sahkan', 'tolak'];

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly SisaPaguService $sisaPagu,
    ) {}

    protected function model(): string
    {
        return Spj::class;
    }

    public function kolomCari(): array
    {
        return ['spj.nomor_spj', 'unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'spj.id';
    }

    public function query(array $filter = []): Builder
    {
        return Spj::query()->select('spj.*')
            ->join('unit', 'unit.id', '=', 'spj.id_unit')
            ->where('spj.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with('unit')
            ->withCount('rincian')
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('spj.jenis', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('spj.status', $v))
            ->when($filter['bulan'] ?? null, fn ($q, $v) => $q->whereMonth('spj.periode_akhir', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('spj.id_unit', $v));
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
        return ($model->nomor_spj ?: 'Draft #'.$model->id).' – SPJ '.(self::JENIS[$model->jenis] ?? $model->jenis);
    }

    // ------------------------------------------------------------------ header

    protected function siapkan(array $data, Model $model): array
    {
        /** @var Spj $model */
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
                ?? throw new AturanBisnisException('Belum ada jadwal DPA aktif pada TA ini. SPJ dibuat atas DPA aktif (menu Penjadwalan → Jadwal).');
            $data['total_spj'] = '0';
        }

        $this->cekPeriode((int) $data['tahun_anggaran'], (string) $data['periode_awal'], (string) $data['periode_akhir']);
        if ($model->exists) {
            $luar = $model->rincian()->where(fn ($q) => $q->where('tanggal_bukti', '<', $data['periode_awal'])->orWhere('tanggal_bukti', '>', $data['periode_akhir']))->count();
            if ($luar > 0) {
                throw new AturanBisnisException("$luar bukti bertanggal di luar periode baru; ubah tanggal buktinya terlebih dahulu.");
            }
        }

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        /** @var Spj $model */
        if ($model->status !== 'draft' || filled($model->nomor_spj)) {
            throw new AturanBisnisException('Hanya SPJ draft yang belum bernomor yang dapat dihapus.');
        }
    }

    // ------------------------------------------------------------------ bukti

    /**
     * Ganti seluruh bukti. $baris: [{id_dpa_rincian, tanggal_bukti, nomor_bukti, uraian, id_pihak_ketiga?, nilai}].
     * Σ per rincian dibatasi sisa pagu; total dibatasi kas bendahara.
     */
    public function simpanRincian(Spj $spj, array $baris): void
    {
        $this->workflow->pastikanBolehDiubah($spj);

        $nilai = [];
        $pihak = [];
        foreach ($baris as $b) {
            $tanggal = (string) $b['tanggal_bukti'];
            if ($tanggal < $spj->periode_awal->toDateString() || $tanggal > $spj->periode_akhir->toDateString()) {
                throw new AturanBisnisException("Tanggal bukti {$b['nomor_bukti']} harus dalam periode SPJ ({$spj->periode_awal->format('d-m-Y')} s.d. {$spj->periode_akhir->format('d-m-Y')}).");
            }
            $id = (int) $b['id_dpa_rincian'];
            $nilai[$id] = bcadd($nilai[$id] ?? '0', (string) $b['nilai'], 2);
            if (! empty($b['id_pihak_ketiga'])) {
                $pihak[(int) $b['id_pihak_ketiga']] = true;
            }
        }
        if ($pihak && PihakKetiga::query()->where('active', true)->whereKey(array_keys($pihak))->count() !== count($pihak)) {
            throw new AturanBisnisException('Pihak ketiga pada bukti tidak ditemukan atau sudah nonaktif.');
        }
        $total = array_reduce($nilai, fn ($c, $v) => bcadd($c, $v, 2), '0');

        DB::transaction(function () use ($spj, $baris, $nilai, $total) {
            Spj::query()->whereKey($spj->id)->lockForUpdate()->first();
            $opsi = ['tahun' => $spj->tahun_anggaran, 'kecuali_spj' => $spj->id, 'cek_spd' => false];
            $posisi = $this->sisaPagu->rincian($spj->id_unit, $opsi);
            $this->sisaPagu->pastikan($spj->id_unit, $nilai, $opsi);
            $this->cekKas($spj, $total);

            $spj->rincian()->delete();
            foreach ($baris as $b) {
                $p = $posisi->get((int) $b['id_dpa_rincian']);
                $spj->rincian()->create([
                    'id_dpa_rincian' => $p['id'], 'id_akun' => $p['id_akun'], 'id_rincian_akar' => $p['id_rincian_akar'],
                    'id_pihak_ketiga' => ($b['id_pihak_ketiga'] ?? null) ?: null, 'tanggal_bukti' => $b['tanggal_bukti'],
                    'nomor_bukti' => trim((string) $b['nomor_bukti']), 'uraian' => trim((string) $b['uraian']), 'nilai' => bcadd((string) $b['nilai'], '0', 2),
                ]);
            }
            $spj->forceFill(['total_spj' => $total])->save();
        });
    }

    // ------------------------------------------------------------------ alur

    public function jalankan(Spj $spj, string $aksi, ?string $alasan = null): Spj
    {
        if (! in_array($aksi, self::AKSI, true)) {
            abort(404);
        }

        return $this->workflow->jalankan($spj, $aksi, $alasan, function (Spj $d) use ($aksi) {
            if (in_array($aksi, ['ajukan', 'sahkan'], true) && $masalah = $this->periksa($d)) {
                throw new AturanBisnisException('SPJ belum dapat '.($aksi === 'ajukan' ? 'diajukan' : 'disahkan').': '.$masalah[0]);
            }
            if ($aksi === 'sahkan') {
                $d->forceFill(['tanggal_pengesahan' => now()->toDateString()]);
            }
        });
    }

    public function aksiTersedia(Spj $spj): array
    {
        return array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($spj)));
    }

    /**
     * Seluruh aturan SPJ untuk ajukan/sahkan (juga ditampilkan di halaman rincian).
     *
     * @return list<string>
     */
    public function periksa(Spj $spj): array
    {
        $m = [];
        $tahun = (int) $spj->tahun_anggaran;

        if ($this->sisaPagu->jadwalDpaAktif($tahun) === null) {
            $m[] = 'Belum ada jadwal DPA aktif pada TA ini.';
        }

        $rincian = $spj->rincian()->get();
        $total = (string) ($rincian->sum('nilai') ?: '0');
        if ($rincian->isEmpty()) {
            $m[] = 'Bukti SPJ belum diisi.';
        } elseif (bccomp($total, (string) $spj->total_spj, 2) !== 0) {
            $m[] = 'Σ bukti (Rp '.$this->rupiah($total).') tidak sama dengan total SPJ (Rp '.$this->rupiah((string) $spj->total_spj).'); simpan ulang bukti.';
        }

        $luar = $rincian->filter(fn ($r) => $r->tanggal_bukti->lt($spj->periode_awal) || $r->tanggal_bukti->gt($spj->periode_akhir))->count();
        if ($luar > 0) {
            $m[] = "$luar bukti bertanggal di luar periode SPJ.";
        }

        if ($rincian->isNotEmpty()) {
            $nilai = $rincian->groupBy('id_dpa_rincian')->map(fn ($g) => (string) $g->sum('nilai'))->all();
            array_push($m, ...$this->sisaPagu->periksa($spj->id_unit, $nilai, ['tahun' => $tahun, 'kecuali_spj' => $spj->id, 'cek_spd' => false]));

            $pihak = $rincian->pluck('id_pihak_ketiga')->filter()->unique();
            if ($pihak->isNotEmpty() && PihakKetiga::query()->where('active', true)->whereKey($pihak)->count() !== $pihak->count()) {
                $m[] = 'Pihak ketiga pada bukti tidak ditemukan atau sudah nonaktif.';
            }
        }

        try {
            $this->cekKas($spj, $total);
        } catch (AturanBisnisException $e) {
            $m[] = $e->getMessage();
        }

        return $m;
    }

    /**
     * Posisi kas bendahara untuk jenis SPJ ini (di luar SPJ $kecuali dan STS $kecualiSts).
     *
     * @return array{kas: string, terpakai: string, disetor: string, tersedia: string, label: string}
     */
    public function kas(int $idUnit, int $tahun, string $jenis, ?int $kecuali = null, ?int $kecualiSts = null): array
    {
        $sp2dSah = fn (string $jenisSpp) => (string) (DB::table('sp2d')->join('spm', 'spm.id', '=', 'sp2d.id_spm')
            ->where('spm.id_unit', $idUnit)->where('spm.tahun_anggaran', $tahun)->where('spm.jenis', $jenisSpp)
            ->whereIn('sp2d.status', SisaPaguService::SP2D_SAH)->whereNull('sp2d.deleted_at')->sum('sp2d.nilai_brutto') ?: '0');

        $spj = Spj::query()->where('tahun_anggaran', $tahun)->where('id_unit', $idUnit)->where('jenis', $jenis)
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali));

        if ($jenis === 'UP_GU') {
            // SPJ yang sudah diganti: dirujuk SPP GU yang SP2D-nya terbit/cair
            $diganti = DB::table('spp')->join('spm', 'spm.id_spp', '=', 'spp.id')->join('sp2d', 'sp2d.id_spm', '=', 'spm.id')
                ->where('spp.jenis', 'GU')->whereNotNull('spp.id_spj')->whereIn('sp2d.status', SisaPaguService::SP2D_SAH)
                ->whereNull('sp2d.deleted_at')->select('spp.id_spj');
            $kas = $sp2dSah('UP');
            $terpakai = (string) ($spj->whereNotIn('id', $diganti)->sum('total_spj') ?: '0');
            $label = 'Kas UP (Σ SP2D UP) dikurangi SPJ UP/GU yang belum diganti SP2D GU';
        } else {
            $kas = $sp2dSah('TU');
            $terpakai = (string) ($spj->sum('total_spj') ?: '0');
            $label = 'Kas TU (Σ SP2D TU) dikurangi SPJ TU lain';
        }

        $disetor = bcadd((string) (DB::table('sts')->where('id_unit', $idUnit)->where('tahun_anggaran', $tahun)
            ->where('jenis', $jenis === 'UP_GU' ? 'SISA_UP' : 'SISA_TU')->whereIn('status', RealisasiPendapatanService::STS_AKTIF)->whereNull('deleted_at')
            ->when($kecualiSts, fn ($q) => $q->where('id', '!=', $kecualiSts))->sum('total') ?: '0'), '0', 2);
        $kas = bcadd($kas, '0', 2);
        $terpakai = bcadd($terpakai, '0', 2);

        return ['kas' => $kas, 'terpakai' => $terpakai, 'disetor' => $disetor, 'tersedia' => bcsub(bcsub($kas, $terpakai, 2), $disetor, 2),
            'label' => $label.' dan setoran sisa ke RKUD'];
    }

    /** Catatan tolak terakhir (spj tidak punya kolom alasan; disimpan di approval_log). */
    public function alasanTolak(Spj $spj): ?string
    {
        return $spj->status === 'ditolak' ? ApprovalLog::query()->where('dokumen_type', 'spj')->where('dokumen_id', $spj->id)
            ->where('langkah', 'tolak')->latest('id')->value('catatan') : null;
    }

    // ------------------------------------------------------------------ bantuan

    private function cekKas(Spj $spj, string $total): void
    {
        $k = $this->kas($spj->id_unit, (int) $spj->tahun_anggaran, $spj->jenis, $spj->id);
        if (bccomp($total, $k['tersedia'], 2) > 0) {
            $jenis = self::JENIS[$spj->jenis];
            throw new AturanBisnisException("Total SPJ Rp {$this->rupiah($total)} melebihi kas $jenis bendahara yang tersedia Rp {$this->rupiah($k['tersedia'])}"
                ." (SP2D {$this->rupiah($k['kas'])} − SPJ lain {$this->rupiah($k['terpakai'])}"
                .(bccomp($k['disetor'], '0', 2) > 0 ? " − setoran sisa {$this->rupiah($k['disetor'])}" : '').').');
        }
    }

    private function cekPeriode(int $tahun, string $awal, string $akhir): void
    {
        if ((int) substr($awal, 0, 4) !== $tahun || (int) substr($akhir, 0, 4) !== $tahun) {
            throw new AturanBisnisException("Periode SPJ harus dalam TA $tahun.");
        }
        if ($awal > $akhir) {
            throw new AturanBisnisException('Awal periode SPJ tidak boleh setelah akhir periode.');
        }
    }

    private function rupiah(string $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
