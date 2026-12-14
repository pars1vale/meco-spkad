<?php

namespace App\Services\Referensi;

use App\Exceptions\AturanBisnisException;
use App\Models\Referensi\SumberDana;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SumberDanaService extends MasterDataService
{
    protected function model(): string
    {
        return SumberDana::class;
    }

    public function kolomCari(): array
    {
        return ['kode_dana', 'nama_dana', 'sumber_dana'];
    }

    public function urutDefault(): ?string
    {
        return 'kode_dana';
    }

    public function query(array $filter = []): Builder
    {
        return SumberDana::query()->where('tahun_anggaran', $this->tahun())
            ->when(isset($filter['active']) && $filter['active'] !== '', fn ($q) => $q->where('active', (bool) $filter['active']));
    }

    public function label(Model $model): string
    {
        return $model->kode_dana.' – '.$model->nama_dana;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['tahun_anggaran'] = $model->exists ? $model->tahun_anggaran : $this->tahun();
        $data['kode_dana'] = trim($data['kode_dana']);

        $dipakai = SumberDana::query()->where('tahun_anggaran', $data['tahun_anggaran'])->where('kode_dana', $data['kode_dana'])
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))->exists();
        if ($dipakai) {
            throw new AturanBisnisException("Kode sumber dana \"{$data['kode_dana']}\" sudah ada pada TA {$data['tahun_anggaran']}.");
        }

        return $data;
    }
}
