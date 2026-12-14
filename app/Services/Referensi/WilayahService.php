<?php

namespace App\Services\Referensi;

use App\Exceptions\AturanBisnisException;
use App\Models\Referensi\Wilayah;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Wilayah bertingkat: daerah > distrik/kecamatan > kampung/kelurahan/desa. */
class WilayahService extends MasterDataService
{
    public const JENIS = ['daerah' => 'Daerah', 'distrik' => 'Distrik', 'kecamatan' => 'Kecamatan', 'kampung' => 'Kampung', 'kelurahan' => 'Kelurahan', 'desa' => 'Desa'];

    private const TINGKAT = ['daerah' => 1, 'distrik' => 2, 'kecamatan' => 2, 'kampung' => 3, 'kelurahan' => 3, 'desa' => 3];

    protected function model(): string
    {
        return Wilayah::class;
    }

    public function kolomCari(): array
    {
        return ['wilayah.kode_wilayah', 'wilayah.nama_wilayah'];
    }

    public function urutDefault(): ?string
    {
        return 'wilayah.nama_wilayah';
    }

    public function query(array $filter = []): Builder
    {
        return Wilayah::query()->with('induk')
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('jenis', $v))
            ->when($filter['induk'] ?? null, fn ($q, $v) => $q->where('id_induk', $v));
    }

    public function label(Model $model): string
    {
        return self::JENIS[$model->jenis].' '.$model->nama_wilayah;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $tingkat = self::TINGKAT[$data['jenis']];

        if ($tingkat === 1) {
            $data['id_induk'] = null;
        } else {
            $induk = empty($data['id_induk']) ? null : Wilayah::query()->find($data['id_induk']);
            if (! $induk || self::TINGKAT[$induk->jenis] !== $tingkat - 1) {
                throw new AturanBisnisException($tingkat === 2
                    ? 'Distrik/kecamatan wajib memiliki induk berjenis daerah.'
                    : 'Kampung/kelurahan/desa wajib memiliki induk berjenis distrik/kecamatan.');
            }
        }

        return $data;
    }
}
