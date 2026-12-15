<?php

namespace App\Services\Organisasi;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Organisasi\UnitBidangUrusan;
use App\Models\Referensi\BidangUrusan;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Perangkat daerah (SKPD = unit tanpa induk, sub unit menunjuk id_induk) per tahun anggaran.
 * Daftar & pilihan unit dibatasi cakupan akses user (HasAksesUnit).
 *
 * Aturan: kode unik per TA; hierarki satu tingkat (induk harus SKPD, SKPD yang punya sub unit tidak
 * dapat dijadikan sub unit); bidang urusan maks. 3, urutan pilihan = level 1..3.
 */
class UnitService extends MasterDataService
{
    public const MAKS_BIDANG_URUSAN = 3;

    protected function model(): string
    {
        return Unit::class;
    }

    public function kolomCari(): array
    {
        return ['unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'unit.kode_unit';
    }

    public function query(array $filter = []): Builder
    {
        return Unit::query()
            ->select('unit.*')
            ->with(['induk', 'unitBidangUrusan' => fn ($q) => $q->orderBy('level')->with('bidangUrusan')])
            ->where('unit.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->when(in_array($filter['skpd'] ?? null, ['1', 1, true], true), fn ($q) => $q->whereNull('unit.id_induk'))
            ->when(($filter['jenis'] ?? null) === 'skpd', fn ($q) => $q->whereNull('unit.id_induk'))
            ->when(($filter['jenis'] ?? null) === 'sub', fn ($q) => $q->whereNotNull('unit.id_induk'))
            ->when($filter['induk'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('unit.id_induk', $v)->orWhere('unit.id', $v)))
            ->when(isset($filter['active']) && $filter['active'] !== '', fn ($q) => $q->where('unit.active', (bool) $filter['active']));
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
        return $model->kode_unit.' – '.$model->nama_unit;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $tahun = $model->exists ? $model->tahun_anggaran : $this->tahun();
        $data['tahun_anggaran'] = $tahun;

        $ganda = Unit::query()->where('tahun_anggaran', $tahun)->where('kode_unit', $data['kode_unit'])
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))->exists();
        if ($ganda) {
            throw new AturanBisnisException("Kode unit {$data['kode_unit']} sudah dipakai pada TA $tahun.");
        }

        if (! empty($data['id_induk'])) {
            $induk = Unit::query()->where('tahun_anggaran', $tahun)->find($data['id_induk'])
                ?? throw new AturanBisnisException('Unit induk tidak ditemukan pada TA yang sama.');

            if ($model->exists && $induk->is($model)) {
                throw new AturanBisnisException('Unit tidak dapat menjadi induk bagi dirinya sendiri.');
            }
            if ($induk->id_induk !== null) {
                throw new AturanBisnisException("Induk harus SKPD; \"{$induk->nama_unit}\" adalah sub unit.");
            }
            if ($model->exists && $model->subUnit()->exists()) {
                throw new AturanBisnisException('Unit ini masih memiliki sub unit sehingga tidak dapat dijadikan sub unit.');
            }
        } else {
            $data['id_induk'] = null;
        }

        $bidang = array_values(array_unique(array_map('intval', $data['bidang_urusan'] ?? [])));
        if (count($bidang) > self::MAKS_BIDANG_URUSAN) {
            throw new AturanBisnisException('Bidang urusan maksimal '.self::MAKS_BIDANG_URUSAN.'.');
        }
        if (count($bidang) !== BidangUrusan::query()->whereKey($bidang)->count()) {
            throw new AturanBisnisException('Bidang urusan tidak ditemukan.');
        }
        $data['bidang_urusan'] = $bidang;

        return $data;
    }

    protected function setelahSimpan(Model $model, array $data): void
    {
        $model->unitBidangUrusan()->delete();

        foreach ($data['bidang_urusan'] as $i => $idBidang) {
            UnitBidangUrusan::query()->create([
                'id_unit' => $model->id,
                'id_bidang_urusan' => $idBidang,
                'tahun_anggaran' => $model->tahun_anggaran,
                'level' => $i + 1,
            ]);
        }
    }

    protected function cekHapus(Model $model): void
    {
        if ($model->subUnit()->exists()) {
            throw new AturanBisnisException("\"{$model->nama_unit}\" masih memiliki sub unit; hapus atau pindahkan sub unitnya terlebih dahulu.");
        }
    }
}
