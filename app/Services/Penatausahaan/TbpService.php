<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penatausahaan\Tbp;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12g2: TBP (P01) — Tanda Bukti Pembayaran pendapatan yang diterima Bendahara Penerimaan SKPD.
 *
 * Header: unit dalam cakupan pada TA aktif, jadwal DPA aktif ada dan unit punya DPA pendapatan sah; tanggal dalam TA
 * dan tidak di masa depan; penyetor, cara terima (tunai/bank), uraian. Unit terkunci setelah dibuat.
 *
 * Rincian: per rekening pendapatan DPA unit (RealisasiPendapatanService), satu baris per rekening, nilai > 0.
 * Pendapatan tidak dibatasi anggaran (realisasi boleh melampaui target). total = Σ rincian.
 *
 * Alur (config/dokumen_workflow.php): draft → terbitkan (bendahara penerimaan; nomor F17; aturan diperiksa ulang)
 * → disetor lewat STS (12g3). Batal beralasan (bendahara/PA-KPA) dari diterbitkan selama TBP belum masuk STS aktif.
 * Hapus hanya draft tanpa nomor.
 */
class TbpService extends MasterDataService
{
    public const STATUS = ['draft' => 'Draft', 'diterbitkan' => 'Diterbitkan', 'dibatalkan' => 'Dibatalkan'];

    public const CARA = ['tunai' => 'Tunai', 'bank' => 'Transfer bank'];

    public const AKSI = ['terbitkan', 'batal'];

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly SisaPaguService $sisaPagu,
        private readonly RealisasiPendapatanService $pendapatan,
    ) {}

    protected function model(): string
    {
        return Tbp::class;
    }

    public function kolomCari(): array
    {
        return ['tbp.nomor_tbp', 'tbp.nama_penyetor', 'tbp.uraian', 'unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'tbp.id';
    }

    public function query(array $filter = []): Builder
    {
        return Tbp::query()->select('tbp.*')
            ->join('unit', 'unit.id', '=', 'tbp.id_unit')
            ->where('tbp.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with('unit')
            ->withCount('rincian')
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('tbp.status', $v))
            ->when($filter['cara_bayar'] ?? null, fn ($q, $v) => $q->where('tbp.cara_bayar', $v))
            ->when($filter['bulan'] ?? null, fn ($q, $v) => $q->whereMonth('tbp.tanggal_tbp', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('tbp.id_unit', $v));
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
        return ($model->nomor_tbp ?: 'Draft #'.$model->id).' – '.$model->nama_penyetor;
    }

    // ------------------------------------------------------------------ header

    protected function siapkan(array $data, Model $model): array
    {
        /** @var Tbp $model */
        if ($model->exists) {
            $this->workflow->pastikanBolehDiubah($model);
            $data['id_unit'] = $model->id_unit;
            $data['tahun_anggaran'] = $model->tahun_anggaran;
        } else {
            Unit::query()->where('tahun_anggaran', $this->tahun())->aksesUnit()->find($data['id_unit'] ?? 0)
                ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
            $data['tahun_anggaran'] = $this->tahun();
            $this->sisaPagu->jadwalDpaAktif($data['tahun_anggaran'])
                ?? throw new AturanBisnisException('Belum ada jadwal DPA aktif pada TA ini. TBP dibuat atas DPA pendapatan aktif (menu Penjadwalan → Jadwal).');
            if ($this->pendapatan->rekening((int) $data['id_unit'], ['tahun' => $data['tahun_anggaran']])->isEmpty()) {
                throw new AturanBisnisException('Unit ini tidak memiliki DPA pendapatan yang disahkan pada jadwal DPA aktif.');
            }
            $data['total'] = '0';
        }

        $this->cekTanggal((int) $data['tahun_anggaran'], (string) $data['tanggal_tbp']);
        $data['nama_penyetor'] = trim((string) $data['nama_penyetor']);
        $data['uraian'] = trim((string) $data['uraian']);
        $data['cara_bayar'] = isset(self::CARA[$data['cara_bayar'] ?? '']) ? $data['cara_bayar'] : 'tunai';

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        /** @var Tbp $model */
        if ($model->status !== 'draft' || filled($model->nomor_tbp)) {
            throw new AturanBisnisException('Hanya TBP draft yang belum bernomor yang dapat dihapus.');
        }
    }

    // ------------------------------------------------------------------ rincian

    /** Ganti seluruh rincian. $baris: [{id_akun, uraian?, nilai}], satu baris per rekening pendapatan DPA unit. */
    public function simpanRincian(Tbp $tbp, array $baris): void
    {
        $this->workflow->pastikanBolehDiubah($tbp);
        $rekening = $this->pendapatan->rekening($tbp->id_unit, ['tahun' => $tbp->tahun_anggaran]);

        $akun = [];
        foreach ($baris as $b) {
            $id = (int) $b['id_akun'];
            $rekening->has($id) ?: throw new AturanBisnisException('Rekening pendapatan tidak ada pada DPA pendapatan sah unit ini.');
            isset($akun[$id]) && throw new AturanBisnisException("Rekening {$rekening[$id]['kode_akun']} dicantumkan lebih dari sekali; gabungkan nilainya.");
            $akun[$id] = true;
        }

        DB::transaction(function () use ($tbp, $baris, $rekening) {
            Tbp::query()->whereKey($tbp->id)->lockForUpdate()->first();
            $tbp->rincian()->delete();
            $total = '0';
            foreach ($baris as $b) {
                $r = $rekening[(int) $b['id_akun']];
                $nilai = bcadd((string) $b['nilai'], '0', 2);
                $tbp->rincian()->create(['id_dpa_rincian' => $r['id_dpa_rincian'], 'id_akun' => $r['id_akun'],
                    'uraian' => filled($b['uraian'] ?? null) ? trim((string) $b['uraian']) : null, 'nilai' => $nilai]);
                $total = bcadd($total, $nilai, 2);
            }
            $tbp->forceFill(['total' => $total])->save();
        });
    }

    // ------------------------------------------------------------------ alur

    public function jalankan(Tbp $tbp, string $aksi, ?string $alasan = null): Tbp
    {
        in_array($aksi, self::AKSI, true) || abort(404);

        return $this->workflow->jalankan($tbp, $aksi, $alasan, function (Tbp $d) use ($aksi) {
            if ($aksi === 'terbitkan' && $masalah = $this->periksa($d)) {
                throw new AturanBisnisException('TBP belum dapat diterbitkan: '.$masalah[0]);
            }
            if ($aksi === 'batal' && $this->sudahDisetor($d)) {
                throw new AturanBisnisException('TBP sudah masuk STS; batalkan atau keluarkan dari STS-nya terlebih dahulu.');
            }
        });
    }

    public function aksiTersedia(Tbp $tbp): array
    {
        $aksi = array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($tbp)));

        return $tbp->status === 'diterbitkan' && $this->sudahDisetor($tbp) ? array_values(array_diff($aksi, ['batal'])) : $aksi;
    }

    /** @return list<string> */
    public function periksa(Tbp $tbp): array
    {
        $m = [];
        $tahun = (int) $tbp->tahun_anggaran;
        if ($this->sisaPagu->jadwalDpaAktif($tahun) === null) {
            $m[] = 'Belum ada jadwal DPA aktif pada TA ini.';
        }
        try {
            $this->cekTanggal($tahun, $tbp->tanggal_tbp->toDateString());
        } catch (AturanBisnisException $e) {
            $m[] = $e->getMessage();
        }

        $rincian = $tbp->rincian()->get();
        $total = bcadd((string) ($rincian->sum('nilai') ?: '0'), '0', 2);
        if ($rincian->isEmpty()) {
            $m[] = 'Rincian rekening pendapatan belum diisi.';
        } elseif (bccomp($total, (string) $tbp->total, 2) !== 0) {
            $m[] = 'Σ rincian (Rp '.$this->rupiah($total).') tidak sama dengan total TBP (Rp '.$this->rupiah((string) $tbp->total).'); simpan ulang rincian.';
        }
        $rekening = $this->pendapatan->rekening($tbp->id_unit, ['tahun' => $tahun]);
        if ($rincian->contains(fn ($r) => ! $rekening->has($r->id_akun))) {
            $m[] = 'Ada rekening yang tidak lagi terdapat pada DPA pendapatan sah unit (DPA aktif berganti?); perbarui rincian.';
        }

        return $m;
    }

    /** TBP sudah dicantumkan pada STS yang tidak dibatalkan. */
    public function sudahDisetor(Tbp $tbp): bool
    {
        return DB::table('sts_rincian as sr')->join('sts as s', 's.id', '=', 'sr.id_sts')->where('sr.id_tbp', $tbp->id)
            ->whereIn('s.status', RealisasiPendapatanService::STS_AKTIF)->whereNull('s.deleted_at')->exists();
    }

    // ------------------------------------------------------------------ bantuan

    private function cekTanggal(int $tahun, string $tanggal): void
    {
        if ((int) substr($tanggal, 0, 4) !== $tahun) {
            throw new AturanBisnisException("Tanggal TBP harus dalam TA $tahun.");
        }
        if ($tanggal > now()->toDateString()) {
            throw new AturanBisnisException('Tanggal TBP tidak boleh setelah hari ini (uang harus sudah diterima).');
        }
    }

    private function rupiah(string $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
