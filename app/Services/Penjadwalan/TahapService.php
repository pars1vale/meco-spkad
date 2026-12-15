<?php

namespace App\Services\Penjadwalan;

use App\Models\Penjadwalan\Tahap;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Tahap penjadwalan (RKPD, Renja, Murni, Pergeseran, Perubahan, Penatausahaan, ...). Dapat diubah lewat menu. */
class TahapService extends MasterDataService
{
    public const MODUL = ['RKPD' => 'RKPD', 'RENJA' => 'Renja', 'ANGGARAN' => 'Anggaran', 'PENATAUSAHAAN' => 'Penatausahaan'];

    protected function model(): string
    {
        return Tahap::class;
    }

    public function kolomCari(): array
    {
        return ['kode', 'nama_tahap'];
    }

    public function urutDefault(): ?string
    {
        return 'urutan';
    }

    public function query(array $filter = []): Builder
    {
        return Tahap::query()->withCount('subTahap')->when($filter['modul'] ?? null, fn ($q, $v) => $q->where('modul', $v));
    }

    public function label(Model $model): string
    {
        return $model->nama_tahap;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['kode'] = strtoupper(trim($data['kode']));

        return $data;
    }
}
