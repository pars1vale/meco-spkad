<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penatausahaan\Rkud;
use App\Models\Penatausahaan\Sts;
use App\Models\Penatausahaan\Tbp;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12g3–12g4: STS (Surat Tanda Setoran) ke RKUD.
 *
 * Jenis & pembuat (permission per jenis, karena aturan workflow STS memakai satu daftar aksi):
 *   PENDAPATAN                     → bendahara penerimaan (sts.create/edit/ajukan), rincian dari TBP terbit (12g3)
 *   SISA_UP / SISA_TU / CONTRA_POS → bendahara pengeluaran (sts-pengembalian.*) (12g4)
 *
 * Header: unit dalam cakupan pada TA aktif, tanggal setor dalam TA dan ≤ hari ini, RKUD tujuan, uraian; rekening
 * bendahara asal = rekening aktif unit sesuai jenis (penerimaan untuk PENDAPATAN, bila ada). Unit & jenis terkunci.
 *
 * PENDAPATAN: TBP diterbitkan unit yang sama, bertanggal ≤ tanggal STS, belum masuk STS aktif lain (bukan dibatalkan);
 * satu baris sts_rincian per rincian TBP (akun, nilai). total = Σ rincian.
 *
 * SISA_UP / SISA_TU: satu baris nilai > 0, ≤ kas UP/TU bendahara yang tersedia (SpjService::kas: SP2D UP/TU sah − SPJ
 * belum diganti/TU − setoran sisa lain). Setoran ini mengurangi kas bendahara sejak dibuat (bukan dibatalkan).
 * CONTRA_POS: per rincian DPA belanja unit (SisaPaguService); Σ contra pos aktif per id_rincian_akar ≤ realisasi bruto
 * (LS + SPJ). Setelah diterima BUD, nilainya mengurangi realisasi belanja (sisa pagu kembali).
 *
 * Alur (config/dokumen_workflow.php): draft/ditolak → ajukan (pembuat; nomor F17) → terima (Kuasa BUD, pisah tugas:
 * tanggal terima ≥ tanggal STS dan ≤ hari ini + no. referensi bank wajib; nilai diakui sebagai realisasi) | tolak
 * beralasan → perbaiki & ajukan ulang, atau batal beralasan (TBP-nya bebas disetor lewat STS lain). Ajukan & terima
 * memeriksa ulang seluruh aturan. Hapus hanya draft tanpa nomor.
 */
class StsService extends MasterDataService
{
    public const STATUS = ['draft' => 'Draft', 'diajukan' => 'Diajukan', 'diterima_bud' => 'Diterima BUD', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'];

    public const JENIS = ['PENDAPATAN' => 'Pendapatan', 'SISA_UP' => 'Pengembalian sisa UP', 'SISA_TU' => 'Pengembalian sisa TU',
        'CONTRA_POS' => 'Pengembalian belanja (contra pos)'];

    public const KELOMPOK = ['pendapatan' => ['PENDAPATAN'], 'pengembalian' => ['SISA_UP', 'SISA_TU', 'CONTRA_POS']];

    public const AKSI = ['ajukan', 'terima', 'tolak', 'batal'];

    private ?string $kelompok = null;

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly RekeningSkpdService $rekening,
        private readonly SpjService $spj,
        private readonly SisaPaguService $sisaPagu,
    ) {}

    /** Salinan service yang dibatasi satu kelompok jenis (daftar & tambah per menu). */
    public function kelompok(string $kelompok): self
    {
        $s = clone $this;
        $s->kelompok = $kelompok;

        return $s;
    }

    /** Awalan permission pembuat jenis ini. */
    public static function izin(string $jenis): string
    {
        return $jenis === 'PENDAPATAN' ? 'sts' : 'sts-pengembalian';
    }

    protected function model(): string
    {
        return Sts::class;
    }

    public function kolomCari(): array
    {
        return ['sts.nomor_sts', 'sts.uraian', 'unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'sts.id';
    }

    public function query(array $filter = []): Builder
    {
        return Sts::query()->select('sts.*')
            ->join('unit', 'unit.id', '=', 'sts.id_unit')
            ->where('sts.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with(['unit', 'rkud'])
            ->withCount('rincian')
            ->when($this->kelompok, fn ($q, $k) => $q->whereIn('sts.jenis', self::KELOMPOK[$k]))
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('sts.jenis', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('sts.status', $v))
            ->when($filter['bulan'] ?? null, fn ($q, $v) => $q->whereMonth('sts.tanggal_sts', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('sts.id_unit', $v));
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
        return ($model->nomor_sts ?: 'Draft #'.$model->id).' – STS '.(self::JENIS[$model->jenis] ?? $model->jenis);
    }

    public function opsiRkud(): Collection
    {
        return Rkud::query()->with('bank')->orderBy('nama_rekening')->get()
            ->mapWithKeys(fn (Rkud $r) => [$r->id => $r->nama_rekening.' – '.$r->bank->nama_bank.' '.$r->nomor_rekening]);
    }

    // ------------------------------------------------------------------ header

    protected function siapkan(array $data, Model $model): array
    {
        /** @var Sts $model */
        if ($model->exists) {
            $this->workflow->pastikanBolehDiubah($model);
            $this->pastikanIzin($model->jenis, 'edit');
            $data['id_unit'] = $model->id_unit;
            $data['jenis'] = $model->jenis;
            $data['tahun_anggaran'] = $model->tahun_anggaran;
        } else {
            $boleh = $this->kelompok ? self::KELOMPOK[$this->kelompok] : array_keys(self::JENIS);
            in_array($data['jenis'] ?? '', $boleh, true) || throw new AturanBisnisException('Jenis STS tidak dikenal untuk menu ini.');
            $this->pastikanIzin($data['jenis'], 'create');
            Unit::query()->where('tahun_anggaran', $this->tahun())->aksesUnit()->find($data['id_unit'] ?? 0)
                ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
            $data['tahun_anggaran'] = $this->tahun();
            $data['total'] = '0';
        }

        $this->cekTanggal((int) $data['tahun_anggaran'], (string) $data['tanggal_sts']);
        Rkud::query()->find($data['id_rkud'] ?? 0) ?? throw new AturanBisnisException('RKUD tujuan tidak ditemukan.');
        $data['id_rekening_skpd'] = $this->rekening->aktif((int) $data['id_unit'], (int) $data['tahun_anggaran'],
            $data['jenis'] === 'PENDAPATAN' ? 'penerimaan' : 'pengeluaran')?->id;
        $data['uraian'] = trim((string) $data['uraian']);

        if ($model->exists && $data['jenis'] === 'PENDAPATAN') {
            $setelah = $model->rincian()->join('tbp', 'tbp.id', '=', 'sts_rincian.id_tbp')->where('tbp.tanggal_tbp', '>', $data['tanggal_sts'])->count();
            $setelah === 0 || throw new AturanBisnisException('Ada TBP bertanggal setelah tanggal STS baru; keluarkan TBP tersebut terlebih dahulu.');
        }

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        /** @var Sts $model */
        $this->pastikanIzin($model->jenis, 'edit');
        if ($model->status !== 'draft' || filled($model->nomor_sts)) {
            throw new AturanBisnisException('Hanya STS draft yang belum bernomor yang dapat dihapus.');
        }
    }

    // ------------------------------------------------------------------ rincian PENDAPATAN (TBP)

    /** TBP terbit unit yang belum masuk STS aktif mana pun (di luar STS $kecuali), s.d. tanggal $sampai. */
    public function tbpSiapSetor(int $idUnit, int $tahun, ?int $kecuali = null, ?string $sampai = null): Collection
    {
        return Tbp::query()->where('id_unit', $idUnit)->where('tahun_anggaran', $tahun)->where('status', 'diterbitkan')
            ->when($sampai, fn ($q) => $q->where('tanggal_tbp', '<=', $sampai))
            ->whereNotExists(fn ($q) => $q->from('sts_rincian as sr')->join('sts as s', 's.id', '=', 'sr.id_sts')->whereColumn('sr.id_tbp', 'tbp.id')
                ->whereIn('s.status', RealisasiPendapatanService::STS_AKTIF)->whereNull('s.deleted_at')
                ->when($kecuali, fn ($q2) => $q2->where('s.id', '!=', $kecuali))->select(DB::raw(1)))
            ->orderBy('tanggal_tbp')->orderBy('id')->get();
    }

    /** Ganti daftar TBP yang disetor STS pendapatan ini. */
    public function simpanTbp(Sts $sts, array $idTbp): void
    {
        $sts->jenis === 'PENDAPATAN' || throw new AturanBisnisException('Hanya STS pendapatan yang disetor dari TBP.');
        $this->workflow->pastikanBolehDiubah($sts);
        $this->pastikanIzin($sts->jenis, 'edit');
        $idTbp = array_values(array_unique(array_map('intval', $idTbp)));

        DB::transaction(function () use ($sts, $idTbp) {
            Sts::query()->whereKey($sts->id)->lockForUpdate()->first();
            $tbp = Tbp::query()->whereKey($idTbp)->with('rincian')->lockForUpdate()->get();
            $siap = $this->tbpSiapSetor($sts->id_unit, (int) $sts->tahun_anggaran, $sts->id, $sts->tanggal_sts->toDateString())->pluck('id')->flip();
            foreach ($idTbp as $id) {
                isset($siap[$id]) || throw new AturanBisnisException('Ada TBP yang tidak dapat disetor: harus TBP terbit unit ini, bertanggal paling lambat tanggal STS, dan belum masuk STS lain.');
            }

            $sts->rincian()->delete();
            $total = '0';
            foreach ($tbp as $t) {
                foreach ($t->rincian as $r) {
                    $sts->rincian()->create(['id_tbp' => $t->id, 'id_tbp_rincian' => $r->id, 'id_dpa_rincian' => $r->id_dpa_rincian, 'id_akun' => $r->id_akun,
                        'uraian' => $t->nomor_tbp.' – '.$t->nama_penyetor, 'nilai' => $r->nilai]);
                    $total = bcadd($total, (string) $r->nilai, 2);
                }
            }
            $sts->forceFill(['total' => $total])->save();
        });
    }

    // ------------------------------------------------------------------ rincian pengembalian (SISA_UP / SISA_TU / CONTRA_POS)

    /** Kas UP/TU bendahara untuk STS sisa (di luar STS ini). */
    public function kasSisa(Sts $sts): array
    {
        return $this->spj->kas($sts->id_unit, (int) $sts->tahun_anggaran, $sts->jenis === 'SISA_UP' ? 'UP_GU' : 'TU', null, $sts->id);
    }

    /**
     * Batas contra pos per rincian DPA unit: realisasi bruto (LS + SPJ) − contra pos aktif lain (di luar STS ini).
     *
     * @return \Illuminate\Support\Collection<int, array> baris SisaPaguService + kunci 'batas_contra', diindeks id_dpa_rincian
     */
    public function batasContra(Sts $sts): Collection
    {
        $lain = DB::table('sts_rincian as cr')->join('sts as c', 'c.id', '=', 'cr.id_sts')
            ->where('c.tahun_anggaran', $sts->tahun_anggaran)->where('c.id_unit', $sts->id_unit)->where('c.jenis', 'CONTRA_POS')
            ->whereIn('c.status', RealisasiPendapatanService::STS_AKTIF)->whereNull('c.deleted_at')->where('c.id', '!=', $sts->id)
            ->groupBy('cr.id_rincian_akar')->selectRaw('cr.id_rincian_akar AS k, SUM(cr.nilai) AS n')->pluck('n', 'k');

        return $this->sisaPagu->rincian($sts->id_unit, ['tahun' => $sts->tahun_anggaran])
            ->map(fn ($r) => $r + ['batas_contra' => bcsub(bcadd($r['realisasi_ls'], $r['realisasi_spj'], 2), (string) ($lain[$r['id_rincian_akar']] ?? '0'), 2)]);
    }

    /** Ganti rincian STS pengembalian. SISA_*: [{nilai, uraian?}] satu baris; CONTRA_POS: [{id_dpa_rincian, nilai, uraian?}]. */
    public function simpanPengembalian(Sts $sts, array $baris): void
    {
        $sts->jenis !== 'PENDAPATAN' || throw new AturanBisnisException('STS pendapatan disetor dari TBP.');
        $this->workflow->pastikanBolehDiubah($sts);
        $this->pastikanIzin($sts->jenis, 'edit');

        DB::transaction(function () use ($sts, $baris) {
            Sts::query()->whereKey($sts->id)->lockForUpdate()->first();
            $total = array_reduce($baris, fn ($c, $b) => bcadd($c, (string) $b['nilai'], 2), '0');
            $buat = [];

            if ($sts->jenis === 'CONTRA_POS') {
                $posisi = $this->batasContra($sts);
                $perRincian = [];
                foreach ($baris as $b) {
                    $id = (int) $b['id_dpa_rincian'];
                    $r = $posisi->get($id) ?? throw new AturanBisnisException("Rincian DPA #$id tidak tersedia pada DPA aktif unit ini.");
                    $perRincian[$id] = bcadd($perRincian[$id] ?? '0', (string) $b['nilai'], 2);
                    $buat[] = ['id_dpa_rincian' => $id, 'id_rincian_akar' => $r['id_rincian_akar'], 'id_akun' => $r['id_akun'],
                        'uraian' => filled($b['uraian'] ?? null) ? trim((string) $b['uraian']) : $r['uraian'], 'nilai' => bcadd((string) $b['nilai'], '0', 2)];
                }
                foreach ($perRincian as $id => $v) {
                    $this->cekContra($posisi[$id], $v);
                }
            } else {
                count($baris) <= 1 || throw new AturanBisnisException('STS sisa UP/TU berisi satu nilai setoran.');
                $this->cekKasSisa($sts, $total);
                foreach ($baris as $b) {
                    $buat[] = ['uraian' => filled($b['uraian'] ?? null) ? trim((string) $b['uraian']) : self::JENIS[$sts->jenis], 'nilai' => bcadd((string) $b['nilai'], '0', 2)];
                }
            }

            $sts->rincian()->delete();
            foreach ($buat as $b) {
                $sts->rincian()->create($b);
            }
            $sts->forceFill(['total' => $total])->save();
        });
    }

    // ------------------------------------------------------------------ alur

    public function jalankan(Sts $sts, string $aksi, array $data = []): Sts
    {
        in_array($aksi, self::AKSI, true) || abort(404);
        if (in_array($aksi, ['ajukan', 'batal'], true)) {
            $this->pastikanIzin($sts->jenis, 'ajukan');
        }

        return $this->workflow->jalankan($sts, $aksi, $data['alasan'] ?? null, function (Sts $d) use ($aksi, $data) {
            if (in_array($aksi, ['ajukan', 'terima'], true) && $masalah = $this->periksa($d)) {
                throw new AturanBisnisException('STS belum dapat '.($aksi === 'ajukan' ? 'diajukan' : 'diterima').': '.$masalah[0]);
            }
            if ($aksi === 'terima') {
                $tanggal = (string) ($data['tanggal_terima'] ?? '');
                $ref = trim((string) ($data['no_ref_bank'] ?? ''));
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $ref === '') {
                    throw new AturanBisnisException('Tanggal terima dan nomor referensi bank (rekening koran / nota kredit) wajib diisi.');
                }
                if ($tanggal < $d->tanggal_sts->toDateString()) {
                    throw new AturanBisnisException('Tanggal terima tidak boleh sebelum tanggal STS ('.$d->tanggal_sts->format('d-m-Y').').');
                }
                if ($tanggal > now()->toDateString()) {
                    throw new AturanBisnisException('Tanggal terima tidak boleh melewati hari ini.');
                }
                $d->forceFill(['tanggal_terima' => $tanggal, 'no_ref_bank' => mb_substr($ref, 0, 100)]);
            }
        });
    }

    public function aksiTersedia(Sts $sts): array
    {
        $aksi = array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($sts)));
        if (! auth()->user()?->can(self::izin($sts->jenis).'.ajukan')) {
            $aksi = array_values(array_diff($aksi, ['ajukan', 'batal']));
        }

        return $aksi;
    }

    /** @return list<string> */
    public function periksa(Sts $sts): array
    {
        $m = [];
        $tahun = (int) $sts->tahun_anggaran;
        try {
            $this->cekTanggal($tahun, $sts->tanggal_sts->toDateString());
        } catch (AturanBisnisException $e) {
            $m[] = $e->getMessage();
        }

        $rincian = $sts->rincian()->get();
        $total = bcadd((string) ($rincian->sum('nilai') ?: '0'), '0', 2);
        if ($rincian->isEmpty()) {
            $m[] = $sts->jenis === 'PENDAPATAN' ? 'Belum ada TBP yang disetor.' : 'Rincian setoran belum diisi.';
        } elseif (bccomp($total, (string) $sts->total, 2) !== 0) {
            $m[] = 'Σ rincian (Rp '.$this->rupiah($total).') tidak sama dengan total STS (Rp '.$this->rupiah((string) $sts->total).'); simpan ulang rincian.';
        }

        if ($sts->jenis === 'CONTRA_POS' && $rincian->isNotEmpty()) {
            $posisi = $this->batasContra($sts);
            foreach ($rincian->groupBy('id_dpa_rincian') as $id => $g) {
                $r = $posisi->get((int) $id);
                if ($r === null) {
                    $m[] = "Rincian DPA #$id tidak lagi tersedia pada DPA aktif unit ini.";

                    continue;
                }
                try {
                    $this->cekContra($r, bcadd((string) $g->sum('nilai'), '0', 2));
                } catch (AturanBisnisException $e) {
                    $m[] = $e->getMessage();
                }
            }
        }
        if (in_array($sts->jenis, ['SISA_UP', 'SISA_TU'], true) && $rincian->isNotEmpty()) {
            try {
                $this->cekKasSisa($sts, $total);
            } catch (AturanBisnisException $e) {
                $m[] = $e->getMessage();
            }
        }

        if ($sts->jenis === 'PENDAPATAN' && $rincian->isNotEmpty()) {
            $siap = $this->tbpSiapSetor($sts->id_unit, $tahun, $sts->id, $sts->tanggal_sts->toDateString())->pluck('id')->flip();
            $bermasalah = $rincian->pluck('id_tbp')->unique()->reject(fn ($id) => isset($siap[$id]))->count();
            if ($bermasalah > 0) {
                $m[] = "$bermasalah TBP tidak lagi dapat disetor (dibatalkan, bertanggal setelah STS, atau sudah masuk STS lain).";
            }
        }

        return $m;
    }

    /** Catatan tolak/batal terakhir. */
    public function alasan(Sts $sts): ?string
    {
        return in_array($sts->status, ['ditolak', 'dibatalkan'], true) ? $sts->alasan_tolak : null;
    }

    // ------------------------------------------------------------------ bantuan

    private function cekKasSisa(Sts $sts, string $nilai): void
    {
        $k = $this->kasSisa($sts);
        if (bccomp($nilai, $k['tersedia'], 2) > 0) {
            $jenis = $sts->jenis === 'SISA_UP' ? 'UP' : 'TU';
            throw new AturanBisnisException("Setoran Rp {$this->rupiah($nilai)} melebihi kas $jenis bendahara yang tersedia Rp {$this->rupiah($k['tersedia'])}"
                ." (SP2D {$this->rupiah($k['kas'])} − SPJ {$this->rupiah($k['terpakai'])} − setoran sisa lain {$this->rupiah($k['disetor'])}).");
        }
    }

    private function cekContra(array $r, string $nilai): void
    {
        if (bccomp($nilai, $r['batas_contra'], 2) > 0) {
            throw new AturanBisnisException("{$r['kode_akun']} {$r['uraian']}: pengembalian Rp {$this->rupiah($nilai)} melebihi realisasi yang dapat dikembalikan Rp {$this->rupiah($r['batas_contra'])}.");
        }
    }

    private function pastikanIzin(string $jenis, string $aksi): void
    {
        if (! auth()->user()?->can(self::izin($jenis).'.'.$aksi)) {
            throw new AturanBisnisException('Anda tidak memiliki hak untuk '.$aksi.' STS '.mb_strtolower(self::JENIS[$jenis] ?? $jenis).'.');
        }
    }

    private function cekTanggal(int $tahun, string $tanggal): void
    {
        if ((int) substr($tanggal, 0, 4) !== $tahun) {
            throw new AturanBisnisException("Tanggal STS harus dalam TA $tahun.");
        }
        if ($tanggal > now()->toDateString()) {
            throw new AturanBisnisException('Tanggal STS tidak boleh setelah hari ini.');
        }
    }

    private function rupiah(string $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
