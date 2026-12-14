<?php

namespace App\Services\Referensi;

use App\Models\Referensi\SpmLabel;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Label Standar Pelayanan Minimal per tahun anggaran. */
class SpmLabelService extends MasterDataService
{
    protected function model(): string
    {
        return SpmLabel::class;
    }

    public function kolomCari(): array
    {
        return ['abjad_spm', 'spm_teks', 'kode_layanan', 'layanan_teks'];
    }

    public function urutDefault(): ?string
    {
        return 'kode_layanan';
    }

    public function query(array $filter = []): Builder
    {
        return SpmLabel::query()->where('tahun_anggaran', $this->tahun())
            ->when(isset($filter['active']) && $filter['active'] !== '', fn ($q) => $q->where('active', (bool) $filter['active']));
    }

    public function label(Model $model): string
    {
        return $model->kode_layanan.' – '.$model->layanan_teks;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['tahun_anggaran'] = $model->exists ? $model->tahun_anggaran : $this->tahun();

        return $data;
    }
}
