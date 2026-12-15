<?php

namespace App\Services\Penjadwalan;

use App\Models\Penjadwalan\SubTahap;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SubTahapService extends MasterDataService
{
    protected function model(): string
    {
        return SubTahap::class;
    }

    public function kolomCari(): array
    {
        return ['sub_tahap.nama_sub_tahap'];
    }

    public function urutDefault(): ?string
    {
        return 'sub_tahap.id';
    }

    public function query(array $filter = []): Builder
    {
        return SubTahap::query()->with('tahap')->when($filter['tahap'] ?? null, fn ($q, $v) => $q->where('id_tahap', $v));
    }

    public function label(Model $model): string
    {
        return $model->nama_sub_tahap;
    }
}
