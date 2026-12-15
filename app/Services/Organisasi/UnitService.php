<?php

namespace App\Services\Organisasi;

use App\Models\Organisasi\Unit;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Perangkat daerah (SKPD = unit tanpa induk, sub unit menunjuk id_induk) per tahun anggaran.
 * Pilihan unit dibatasi cakupan akses user (HasAksesUnit).
 */
class UnitService extends MasterDataService
{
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
            ->where('unit.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->when(($filter['skpd'] ?? null) === '1', fn ($q) => $q->whereNull('unit.id_induk'))
            ->when($filter['induk'] ?? null, fn ($q, $v) => $q->where('unit.id_induk', $v));
    }

    public function label(Model $model): string
    {
        return $model->kode_unit.' – '.$model->nama_unit;
    }
}
