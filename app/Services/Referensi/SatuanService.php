<?php

namespace App\Services\Referensi;

use App\Models\Referensi\Satuan;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Model;

class SatuanService extends MasterDataService
{
    protected function model(): string
    {
        return Satuan::class;
    }

    public function kolomCari(): array
    {
        return ['nama_satuan'];
    }

    public function urutDefault(): ?string
    {
        return 'nama_satuan';
    }

    public function label(Model $model): string
    {
        return $model->nama_satuan;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['nama_satuan'] = trim($data['nama_satuan']);

        return $data;
    }
}
