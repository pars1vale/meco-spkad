<?php

namespace App\Services\StandarHarga;

use App\Models\StandarHarga\KelompokStandarHarga;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Kelompok standar harga (kode barang/jasa), lintas tahun. */
class KelompokStandarHargaService extends MasterDataService
{
    protected function model(): string
    {
        return KelompokStandarHarga::class;
    }

    public function kolomCari(): array
    {
        return ['kode_kel_standar_harga', 'nama_kel_standar_harga'];
    }

    public function urutDefault(): ?string
    {
        return 'kode_kel_standar_harga';
    }

    public function query(array $filter = []): Builder
    {
        return parent::query()->withCount(['standarHarga as jumlah_item' => fn ($q) => $q->where('tahun_anggaran', $this->tahun())]);
    }

    public function label(Model $model): string
    {
        return $model->kode_kel_standar_harga.' – '.$model->nama_kel_standar_harga;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['kode_kel_standar_harga'] = trim($data['kode_kel_standar_harga']);

        return $data;
    }
}
