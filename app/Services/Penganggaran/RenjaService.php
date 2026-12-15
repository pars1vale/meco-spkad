<?php

namespace App\Services\Penganggaran;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penganggaran\SubKegBl;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Referensi\LabelPrioritas;
use App\Models\Referensi\SubKegiatan;
use App\Models\Referensi\SumberDana;
use App\Models\Referensi\Wilayah;
use App\Services\MasterData\MasterDataService;
use App\Services\Penjadwalan\JadwalService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Renja / sub kegiatan belanja (sub_keg_bl) per jadwal & unit (langkah 8a).
 *
 * Aturan:
 *  - baris baru masuk ke jadwal AKTIF TA berjalan; isi boleh diubah bila status draft/ditolak dan gerbang
 *    jadwal unit terbuka (JadwalService::bolehInput, flag allow_sub_kegiatan)
 *  - sumber dana boleh diubah juga saat input rincian dibuka (allow_rincian_belanja)
 *  - sub kegiatan harus berlaku & aktif pada TA; satu baris per (jadwal, unit, sub kegiatan)
 *  - pagu indikatif diisi TAPD (renja.set-pagu) dan tidak boleh di bawah pagu rincian
 *  - ajukan: ada indikator, waktu pelaksanaan, sumber dana, dan Σ sumber dana = pagu acuan
 *    (pagu rincian bila sudah ada rincian, selainnya pagu indikatif); bila ada rincian, tiap sumber dana = Σ rincian-nya
 */
class RenjaService extends MasterDataService
{
    public const STATUS = [
        'draft' => 'Draft', 'diajukan' => 'Diajukan', 'verifikasi_tapd' => 'Diverifikasi TAPD', 'divalidasi' => 'Divalidasi',
        'ditetapkan' => 'Ditetapkan', 'dikunci' => 'Dikunci', 'ditolak' => 'Ditolak',
    ];

    public const JENIS_INDIKATOR = [
        'capaian_program' => 'Capaian Program',
        'keluaran_kegiatan' => 'Keluaran Kegiatan',
        'hasil_kegiatan' => 'Hasil Kegiatan',
        'keluaran_subkegiatan' => 'Keluaran Sub Kegiatan',
    ];

    public const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function __construct(
        private readonly JadwalService $jadwal,
        private readonly DokumenWorkflowService $workflow,
    ) {}

    protected function model(): string
    {
        return SubKegBl::class;
    }

    public function kolomCari(): array
    {
        return ['sub_kegiatan.kode_lengkap', 'sub_kegiatan.nama_sub_kegiatan', 'unit.nama_unit', 'unit.kode_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'sub_kegiatan.kode_lengkap';
    }

    public function query(array $filter = []): Builder
    {
        return SubKegBl::query()
            ->select('sub_keg_bl.*')
            ->join('unit', 'unit.id', '=', 'sub_keg_bl.id_unit')
            ->join('sub_kegiatan', 'sub_kegiatan.id', '=', 'sub_keg_bl.id_sub_kegiatan')
            ->with(['unit', 'subKegiatan', 'jadwal'])
            ->withSum('sumberdana as total_sumber_dana', 'nominal')
            ->where('sub_keg_bl.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->when($filter['jadwal'] ?? null, fn ($q, $v) => $q->where('sub_keg_bl.id_jadwal', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('sub_keg_bl.id_unit', $v)->orWhere('unit.id_induk', $v)))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('sub_keg_bl.status', $v));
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
        return $model->subKegiatan->kode_lengkap.' – '.$model->subKegiatan->nama_sub_kegiatan;
    }

    /** Jadwal default daftar: jadwal aktif, selainnya jadwal terakhir TA berjalan. */
    public function jadwalDefault(): ?Jadwal
    {
        return Jadwal::query()->where('tahun_anggaran', $this->tahun())
            ->orderByRaw("status = 'aktif' DESC")->orderByDesc('waktu_mulai')->first();
    }

    public function jadwalAktif(): ?Jadwal
    {
        return Jadwal::query()->where('tahun_anggaran', $this->tahun())->where('status', 'aktif')->first();
    }

    /** Pagu pembanding sumber dana: pagu rincian bila sudah ada rincian, selainnya pagu indikatif. */
    public static function paguAcuan(SubKegBl $m): string
    {
        return bccomp((string) $m->pagu_rincian, '0', 2) > 0 ? (string) $m->pagu_rincian : (string) $m->pagu_indikatif;
    }

    // ------------------------------------------------------------------ simpan / hapus

    public function simpan(array $data, ?Model $model = null): Model
    {
        return DB::transaction(function () use ($data, $model) {
            // baris yang pernah dihapus (soft delete) dengan kunci sama dipulihkan: UNIQUE mencakup baris terhapus
            if ($model === null && ($jadwal = $this->jadwalAktif())) {
                $lama = SubKegBl::onlyTrashed()->where('id_jadwal', $jadwal->id)
                    ->where('id_unit', $data['id_unit'] ?? 0)->where('id_sub_kegiatan', $data['id_sub_kegiatan'] ?? 0)->first();
                if ($lama) {
                    $this->cekGerbang($lama->setRelation('jadwal', $jadwal), 'allow_sub_kegiatan');
                    $lama->restore();
                    $lama->indikator()->delete();
                    $lama->sumberdana()->delete();
                    $lama->forceFill(['status' => 'draft', 'pagu_indikatif' => 0, 'deleted_by' => null])->save();
                    $model = $lama;
                }
            }

            return parent::simpan($data, $model);
        });
    }

    protected function siapkan(array $data, Model $model): array
    {
        if ($model->exists) {
            $this->workflow->pastikanBolehDiubah($model);
            // unit & sub kegiatan tidak berubah setelah dibuat
            $data['id_unit'] = $model->id_unit;
            $data['id_sub_kegiatan'] = $model->id_sub_kegiatan;
            $jadwal = $model->jadwal;
        } else {
            $jadwal = $this->jadwalAktif()
                ?? throw new AturanBisnisException("Belum ada jadwal aktif pada TA {$this->tahun()}.");
            $data['id_jadwal'] = $jadwal->id;
            $data['tahun_anggaran'] = $jadwal->tahun_anggaran;

            $unit = Unit::query()->where('tahun_anggaran', $jadwal->tahun_anggaran)->aksesUnit()->find($data['id_unit'])
                ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');

            $sub = SubKegiatan::query()->whereKey($data['id_sub_kegiatan'])->where('active', true)
                ->where('berlaku_dari', '<=', $jadwal->tahun_anggaran)
                ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>=', $jadwal->tahun_anggaran))
                ->first() ?? throw new AturanBisnisException("Sub kegiatan tidak berlaku atau tidak aktif pada TA {$jadwal->tahun_anggaran}.");

            $ganda = SubKegBl::query()->where('id_jadwal', $jadwal->id)->where('id_unit', $unit->id)->where('id_sub_kegiatan', $sub->id)
                ->when($model->getKey(), fn ($q) => $q->whereKeyNot($model->getKey()))->exists();
            if ($ganda) {
                throw new AturanBisnisException("Sub kegiatan {$sub->kode_lengkap} sudah ada untuk {$unit->nama_unit} pada jadwal ini.");
            }
        }

        $this->cekGerbang($model->setRelation('jadwal', $jadwal)->forceFill(['id_unit' => $data['id_unit']]), 'allow_sub_kegiatan');

        if (isset($data['waktu_pelaksanaan_start'], $data['waktu_pelaksanaan_finish'])
            && $data['waktu_pelaksanaan_finish'] < $data['waktu_pelaksanaan_start']) {
            throw new AturanBisnisException('Bulan selesai pelaksanaan tidak boleh sebelum bulan mulai.');
        }

        $data['lokasi'] = array_values(array_unique(array_map('intval', $data['lokasi'] ?? [])));
        if (count($data['lokasi']) !== Wilayah::query()->whereKey($data['lokasi'])->count()) {
            throw new AturanBisnisException('Lokasi tidak ditemukan.');
        }

        $data['label'] = array_values(array_unique(array_map('intval', $data['label'] ?? [])));
        $tahun = $jadwal->tahun_anggaran;
        $labelSah = LabelPrioritas::query()->whereKey($data['label'])->where('tahun_awal', '<=', $tahun)
            ->where(fn ($q) => $q->whereNull('tahun_akhir')->orWhere('tahun_akhir', '>=', $tahun))->count();
        if (count($data['label']) !== $labelSah) {
            throw new AturanBisnisException("Label prioritas tidak ditemukan atau tidak berlaku pada TA $tahun.");
        }

        return $data;
    }

    protected function setelahSimpan(Model $model, array $data): void
    {
        $model->lokasi()->delete();
        foreach ($data['lokasi'] as $id) {
            $model->lokasi()->create(['id_wilayah' => $id]);
        }

        $model->label()->delete();
        foreach ($data['label'] as $id) {
            $model->label()->create(['id_label_prioritas' => $id]);
        }
    }

    protected function cekHapus(Model $model): void
    {
        $this->workflow->pastikanBolehDiubah($model);
        $this->cekGerbang($model, 'allow_sub_kegiatan');

        if ($model->kelompok()->exists()) {
            throw new AturanBisnisException('"'.$this->label($model).'" sudah memiliki rincian belanja; hapus rinciannya terlebih dahulu.');
        }
    }

    // ------------------------------------------------------------------ bagian detail

    /**
     * Ganti daftar sumber dana. Baris yang sudah ada diperbarui (id tetap, karena dirujuk rincian & DPA),
     * baris baru ditambah, baris yang tidak dikirim dihapus.
     *
     * @param  array<int, array{id_sumber_dana: int, nominal: numeric-string}>  $baris
     */
    public function aturSumberDana(SubKegBl $m, array $baris): void
    {
        DB::transaction(function () use ($m, $baris) {
            $m = SubKegBl::query()->lockForUpdate()->with('jadwal')->findOrFail($m->id);
            $this->workflow->pastikanBolehDiubah($m);
            $this->cekGerbang($m, 'allow_sub_kegiatan', 'allow_rincian_belanja');

            $ids = array_map(fn ($b) => (int) $b['id_sumber_dana'], $baris);
            if (count($ids) !== count(array_unique($ids))) {
                throw new AturanBisnisException('Sumber dana yang sama tidak boleh dipilih dua kali.');
            }
            $sah = SumberDana::query()->whereKey($ids)->where('tahun_anggaran', $m->tahun_anggaran)->where('active', true)->count();
            if ($sah !== count($ids)) {
                throw new AturanBisnisException("Sumber dana tidak ditemukan atau tidak aktif pada TA {$m->tahun_anggaran}.");
            }

            // reject(), bukan except(): Eloquent\Collection::except() menyaring berdasarkan primary key model
            $dibuang = $m->sumberdana()->get()->reject(fn ($d) => in_array((int) $d->id_sumber_dana, $ids, true));
            foreach ($baris as $b) {
                $m->sumberdana()->updateOrCreate(['id_sumber_dana' => (int) $b['id_sumber_dana']], ['nominal' => $b['nominal']]);
            }

            foreach ($dibuang as $hapus) {
                try {
                    $hapus->delete();
                } catch (QueryException $e) {
                    if (($e->errorInfo[1] ?? null) === 1451) {
                        throw new AturanBisnisException("Sumber dana \"{$hapus->sumberDana->nama_dana}\" masih dipakai rincian belanja dan tidak dapat dihapus.");
                    }
                    throw $e;
                }
            }
        });
    }

    /** @param  array<int, array{jenis: string, uraian: string, id_satuan: ?int, target: ?string}>  $baris */
    public function aturIndikator(SubKegBl $m, array $baris): void
    {
        DB::transaction(function () use ($m, $baris) {
            $m = SubKegBl::query()->lockForUpdate()->with('jadwal')->findOrFail($m->id);
            $this->workflow->pastikanBolehDiubah($m);
            $this->cekGerbang($m, 'allow_sub_kegiatan');

            $m->indikator()->delete();
            foreach ($baris as $b) {
                $m->indikator()->create([
                    'jenis' => $b['jenis'], 'uraian' => $b['uraian'], 'id_satuan' => $b['id_satuan'] ?? null, 'target' => $b['target'] ?? null,
                ]);
            }
        });
    }

    /** Pagu indikatif (TAPD): selama dokumen masih draft/ditolak dan jadwalnya aktif. */
    public function aturPagu(SubKegBl $m, string $pagu): void
    {
        DB::transaction(function () use ($m, $pagu) {
            $m = SubKegBl::query()->lockForUpdate()->with('jadwal')->findOrFail($m->id);
            $this->workflow->pastikanBolehDiubah($m);

            if ($m->jadwal->status !== 'aktif') {
                throw new AturanBisnisException("Pagu indikatif hanya dapat diatur saat jadwal \"{$m->jadwal->nama_jadwal}\" aktif.");
            }
            if (bccomp($pagu, (string) $m->pagu_rincian, 2) < 0) {
                throw new AturanBisnisException('Pagu indikatif tidak boleh di bawah total rincian belanja (Rp '.number_format((float) $m->pagu_rincian, 2, ',', '.').').');
            }

            $m->forceFill(['pagu_indikatif' => $pagu])->save();
        });
    }

    public function ajukan(SubKegBl $m, ?string $catatan = null): SubKegBl
    {
        $this->cekGerbang($m, 'allow_sub_kegiatan', 'allow_rincian_belanja');

        return $this->workflow->jalankan($m, 'ajukan', $catatan, function (SubKegBl $d) {
            $masalah = [];
            $acuan = self::paguAcuan($d);
            $totalDana = (string) $d->sumberdana()->sum('nominal');

            if (bccomp($acuan, '0', 2) <= 0) {
                $masalah[] = 'pagu indikatif belum diisi TAPD';
            }
            if (! $d->indikator()->exists()) {
                $masalah[] = 'indikator belum diisi';
            }
            if ($d->waktu_pelaksanaan_start === null || $d->waktu_pelaksanaan_finish === null) {
                $masalah[] = 'waktu pelaksanaan belum diisi';
            }
            if (! $d->sumberdana()->exists()) {
                $masalah[] = 'sumber dana belum diisi';
            } elseif (bccomp($totalDana, $acuan, 2) !== 0) {
                $masalah[] = sprintf('total sumber dana (%s) harus sama dengan pagu (%s)', self::rupiah($totalDana), self::rupiah($acuan));
            } else {
                array_push($masalah, ...app(RkaBelanjaService::class)->cekSumberDana($d));
            }

            if ($masalah) {
                throw new AturanBisnisException('Belum dapat diajukan: '.implode('; ', $masalah).'.');
            }
        });
    }

    /**
     * Salin Renja dari jadwal sumber (jadwal aktif → id_jadwal_sumber) untuk unit yang boleh diakses user dan
     * gerbangnya terbuka. Yang sudah ada di jadwal aktif dilewati. Kelompok & rincian RKA ikut disalin (RkaBelanjaService::salin).
     *
     * @return array{disalin: int, dilewati: int}
     */
    public function salinDariSumber(): array
    {
        $jadwal = $this->jadwalAktif() ?? throw new AturanBisnisException("Belum ada jadwal aktif pada TA {$this->tahun()}.");
        $sumber = $jadwal->jadwalSumber
            ?? throw new AturanBisnisException("Jadwal \"{$jadwal->nama_jadwal}\" tidak memiliki jadwal sumber.");

        return DB::transaction(function () use ($jadwal, $sumber) {
            $sudah = SubKegBl::withTrashed()->where('id_jadwal', $jadwal->id)->get()
                ->map(fn ($r) => $r->id_unit.'|'.$r->id_sub_kegiatan)->flip();
            $tahun = $jadwal->tahun_anggaran;
            $gerbang = [];
            $hasil = ['disalin' => 0, 'dilewati' => 0];

            $asal = SubKegBl::query()->where('id_jadwal', $sumber->id)->aksesUnit()
                ->with(['indikator', 'lokasi', 'label', 'sumberdana', 'subKegiatan'])->get();

            foreach ($asal as $a) {
                $gerbang[$a->id_unit] ??= $this->jadwal->bolehInput($jadwal, $a->id_unit, 'allow_sub_kegiatan')
                    || $this->jadwal->bolehInput($jadwal, $a->id_unit, 'allow_rincian_belanja');
                $s = $a->subKegiatan;
                $berlaku = $s->active && $s->berlaku_dari <= $tahun && ($s->berlaku_sampai === null || $s->berlaku_sampai >= $tahun);

                if (isset($sudah[$a->id_unit.'|'.$a->id_sub_kegiatan]) || ! $gerbang[$a->id_unit] || ! $berlaku) {
                    $hasil['dilewati']++;

                    continue;
                }

                $baru = new SubKegBl($a->only([
                    'id_unit', 'id_sub_kegiatan', 'waktu_pelaksanaan_start', 'waktu_pelaksanaan_finish', 'pagu_indikatif',
                    'pagu_tahun_lalu', 'pagu_tahun_depan', 'pagu_2tahun_depan', 'kode_bl', 'kode_sub_bl', 'active',
                ]) + ['id_jadwal' => $jadwal->id, 'tahun_anggaran' => $tahun, 'id_sub_keg_bl_asal' => $a->id]);
                $baru->save();

                $baru->indikator()->createMany($a->indikator->map->only(['jenis', 'uraian', 'id_satuan', 'target'])->all());
                $baru->lokasi()->createMany($a->lokasi->map->only(['id_wilayah'])->all());
                $baru->label()->createMany($a->label->map->only(['id_label_prioritas'])->all());
                $petaDana = [];
                foreach ($a->sumberdana as $d) {
                    $petaDana[$d->id] = $baru->sumberdana()->create($d->only(['id_sumber_dana', 'nominal']))->id;
                }
                app(RkaBelanjaService::class)->salin($a, $baru, $petaDana);
                $hasil['disalin']++;
            }

            return $hasil;
        });
    }

    /** Gerbang jadwal: salah satu flag harus terbuka untuk unit dokumen. */
    public function cekGerbang(SubKegBl $m, string ...$flag): void
    {
        $jadwal = $m->jadwal;
        foreach ($flag as $f) {
            if ($this->jadwal->bolehInput($jadwal, $m->id_unit, $f)) {
                return;
            }
        }

        throw new AturanBisnisException("Input pada jadwal \"{$jadwal->nama_jadwal}\" tidak sedang dibuka untuk unit ini (jadwal tidak aktif, di luar waktu, atau tahap ini tidak diizinkan).");
    }

    public static function rupiah(string|float|null $nilai): string
    {
        return 'Rp '.number_format((float) $nilai, 2, ',', '.');
    }
}
