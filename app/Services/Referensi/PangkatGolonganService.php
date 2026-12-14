<?php

namespace App\Services\Referensi;

use App\Models\Referensi\PangkatGolongan;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Model;

class PangkatGolonganService extends MasterDataService
{
    protected function model(): string
    {
        return PangkatGolongan::class;
    }

    public function kolomCari(): array
    {
        return ['kode_panggol', 'nama_pangkat', 'nama_golongan'];
    }

    public function urutDefault(): ?string
    {
        return 'kode_panggol';
    }

    public function label(Model $model): string
    {
        return $model->nama_pangkat.' ('.$model->kode_panggol.')';
    }

    protected function siapkan(array $data, Model $model): array
    {
        $model->forceFill([($model->exists ? 'updated_by' : 'created_by') => auth()->id()]);

        return $data;
    }
}
