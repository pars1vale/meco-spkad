<?php

namespace App\Services\Penganggaran;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Referensi\Akun;
use App\Models\Referensi\SumberDana;
use App\Services\MasterData\MasterDataService;
use App\Services\Penjadwalan\JadwalService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Dasar RKA pendapatan & RKA pembiayaan (langkah 8d): satu baris = satu akun level 6 per unit & jadwal,
 * dengan alur dokumen per baris (config/dokumen_workflow.php).
 *
 * Aturan:
 *  - baris baru masuk jadwal AKTIF TA; unit dalam cakupan akses user
 *  - diubah/dihapus hanya saat draft/ditolak dan gerbang jadwal `allow_rincian_belanja` terbuka untuk unitnya
 *    (tahap input rincian anggaran berlaku untuk belanja, pendapatan, dan pembiayaan)
 *  - akun: level 6, aktif, jenis sesuai modul, TA jadwal (subkelas dapat mempersempit, mis. 6.1 / 6.2)
 *  - sumber dana opsional, harus aktif pada TA; nilai > 0
 *  - ajukan per baris atau sekaligus semua baris draft/ditolak yang gerbangnya terbuka
 */
abstract class RkaNonBelanjaService extends MasterDataService
{
    public const GERBANG = 'allow_rincian_belanja';

    public function __construct(
        protected readonly JadwalService $jadwal,
        protected readonly DokumenWorkflowService $workflow,
        protected readonly RenjaService $renja,
    ) {}

    /** 'pendapatan' | 'pembiayaan' (akun.jenis_akun) */
    abstract protected function jenisAkun(): string;

    /** Nama tabel model, mis. rka_pendapatan. */
    public function tabel(): string
    {
        return (new ($this->model()))->getTable();
    }

    public function kolomCari(): array
    {
        return ['akun.kode_akun', 'akun.nama_akun', "{$this->tabel()}.uraian", 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'akun.kode_akun';
    }

    public function query(array $filter = []): Builder
    {
        $t = $this->tabel();

        return $this->model()::query()
            ->select("$t.*")
            ->join('jadwal', 'jadwal.id', '=', "$t.id_jadwal")
            ->join('unit', 'unit.id', '=', "$t.id_unit")
            ->join('akun', 'akun.id', '=', "$t.id_akun")
            ->with(['unit', 'akun', 'jadwal', 'sumberDana'])
            ->where('jadwal.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->when($filter['jadwal'] ?? null, fn ($q, $v) => $q->where("$t.id_jadwal", $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where("$t.id_unit", $v)->orWhere('unit.id_induk', $v)))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where("$t.status", $v));
    }

    protected function queryHapus(): Builder
    {
        return $this->query();
    }

    public function cari(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function label(Model $model): string
    {
        return $model->akun->kode_akun.' '.$model->akun->nama_akun.' – '.$model->uraian;
    }

    /** Akun yang boleh dipilih pada TA. */
    public function queryAkun(int $tahun): Builder
    {
        return Akun::query()->where('tahun_anggaran', $tahun)->where('jenis_akun', $this->jenisAkun())
            ->where('level', RkaBelanjaService::LEVEL_AKUN)->where('active', true);
    }

    /** Pilihan akun select2. */
    public function opsiAkun(string $kata = ''): array
    {
        return $this->queryAkun($this->tahun())
            ->when($kata !== '', fn ($q) => $q->where(fn ($w) => $w->where('kode_akun', 'like', "%$kata%")->orWhere('nama_akun', 'like', "%$kata%")))
            ->orderBy('kode_akun')->limit(30)->get()
            ->map(fn ($a) => ['id' => $a->id, 'text' => "{$a->kode_akun} {$a->nama_akun}"])->all();
    }

    protected function siapkan(array $data, Model $model): array
    {
        if ($model->exists) {
            $this->workflow->pastikanBolehDiubah($model);
            $data['id_unit'] = $model->id_unit; // unit terkunci setelah dibuat
            $jadwal = $model->jadwal;
        } else {
            $jadwal = $this->renja->jadwalAktif() ?? throw new AturanBisnisException("Belum ada jadwal aktif pada TA {$this->tahun()}.");
            $data['id_jadwal'] = $jadwal->id;
            Unit::query()->where('tahun_anggaran', $jadwal->tahun_anggaran)->aksesUnit()->find($data['id_unit'])
                ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        }

        $this->cekGerbang($jadwal, (int) $data['id_unit']);

        $this->queryAkun($jadwal->tahun_anggaran)->whereKey($data['id_akun'])->exists()
            || throw new AturanBisnisException($this->pesanAkun());

        if (! empty($data['id_sumber_dana'])) {
            SumberDana::query()->whereKey($data['id_sumber_dana'])->where('tahun_anggaran', $jadwal->tahun_anggaran)->where('active', true)->exists()
                || throw new AturanBisnisException("Sumber dana tidak ditemukan atau tidak aktif pada TA {$jadwal->tahun_anggaran}.");
        } else {
            $data['id_sumber_dana'] = null;
        }

        return $data;
    }

    protected function pesanAkun(): string
    {
        return "Akun harus akun {$this->jenisAkun()} level 6 yang aktif pada TA jadwal.";
    }

    protected function cekHapus(Model $model): void
    {
        $this->workflow->pastikanBolehDiubah($model);
        $this->cekGerbang($model->jadwal, $model->id_unit);
    }

    public function bolehUbah(Model $model): bool
    {
        return $this->workflow->bolehDiubah($model) && $this->jadwal->bolehInput($model->jadwal, $model->id_unit, self::GERBANG);
    }

    public function ajukan(Model $model, ?string $catatan = null): Model
    {
        $this->cekGerbang($model->jadwal, $model->id_unit);

        return $this->workflow->jalankan($model, 'ajukan', $catatan, function (Model $d) {
            if (bccomp((string) $d->nilai, '0', 2) <= 0) {
                throw new AturanBisnisException('Nilai harus lebih dari 0 sebelum diajukan.');
            }
        });
    }

    /**
     * Ajukan semua baris draft/ditolak pada jadwal aktif dalam cakupan user (opsional satu unit).
     *
     * @return array{diajukan: int, dilewati: int, alasan: ?string}
     */
    public function ajukanSemua(?int $idUnit = null): array
    {
        $jadwal = $this->renja->jadwalAktif() ?? throw new AturanBisnisException("Belum ada jadwal aktif pada TA {$this->tahun()}.");
        $hasil = ['diajukan' => 0, 'dilewati' => 0, 'alasan' => null];
        $baris = $this->query(['jadwal' => $jadwal->id, 'unit' => $idUnit])->whereIn("{$this->tabel()}.status", ['draft', 'ditolak'])->get();

        foreach ($baris as $m) {
            try {
                DB::transaction(fn () => $this->ajukan($m));
                $hasil['diajukan']++;
            } catch (AturanBisnisException $e) {
                $hasil['dilewati']++;
                $hasil['alasan'] ??= $e->getMessage();
            }
        }

        return $hasil;
    }

    protected function cekGerbang(Jadwal $jadwal, int $idUnit): void
    {
        if (! $this->jadwal->bolehInput($jadwal, $idUnit, self::GERBANG)) {
            throw new AturanBisnisException("Input pada jadwal \"{$jadwal->nama_jadwal}\" tidak sedang dibuka untuk unit ini (jadwal tidak aktif, di luar waktu, atau tahap ini tidak diizinkan).");
        }
    }
}
