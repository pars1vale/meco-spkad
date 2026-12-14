<?php

namespace App\Services\Referensi;

use App\Models\Referensi\KemiskinanLabel;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Label penanggulangan kemiskinan ekstrem per tahun anggaran. */
class KemiskinanLabelService extends MasterDataService
{
    protected function model(): string
    {
        return KemiskinanLabel::class;
    }

    public function kolomCari(): array
    {
        return ['kelompok_teks', 'sifat_teks', 'strategi_teks'];
    }

    public function urutDefault(): ?string
    {
        return 'id';
    }

    public function query(array $filter = []): Builder
    {
        return KemiskinanLabel::query()->where('tahun_anggaran', $this->tahun())
            ->when(isset($filter['active']) && $filter['active'] !== '', fn ($q) => $q->where('active', (bool) $filter['active']));
    }

    public function label(Model $model): string
    {
        return Str::limit($model->kelompok_teks.($model->strategi_teks ? ' – '.$model->strategi_teks : ''), 150);
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['tahun_anggaran'] = $model->exists ? $model->tahun_anggaran : $this->tahun();

        return $data;
    }
}
