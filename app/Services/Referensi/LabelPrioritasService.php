<?php

namespace App\Services\Referensi;

use App\Exceptions\AturanBisnisException;
use App\Models\Referensi\LabelPrioritas;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LabelPrioritasService extends MasterDataService
{
    public const LEVEL = ['pusat' => 'Nasional', 'provinsi' => 'Provinsi', 'kabkota' => 'Kabupaten/Kota'];

    protected function model(): string
    {
        return LabelPrioritas::class;
    }

    public function kolomCari(): array
    {
        return ['nama_label'];
    }

    public function urutDefault(): ?string
    {
        return 'nama_label';
    }

    /** Default hanya label yang berlaku pada TA aktif. */
    public function query(array $filter = []): Builder
    {
        $tahun = $this->tahun();

        return LabelPrioritas::query()->with('wilayah')
            ->when($filter['level'] ?? null, fn ($q, $v) => $q->where('level', $v))
            ->when(($filter['berlaku'] ?? 'tahun') !== 'semua', fn ($q) => $q->where('tahun_awal', '<=', $tahun)
                ->where(fn ($q) => $q->whereNull('tahun_akhir')->orWhere('tahun_akhir', '>=', $tahun)));
    }

    public function label(Model $model): string
    {
        return '['.self::LEVEL[$model->level].'] '.$model->nama_label;
    }

    protected function siapkan(array $data, Model $model): array
    {
        if (isset($data['tahun_akhir']) && $data['tahun_akhir'] < $data['tahun_awal']) {
            throw new AturanBisnisException('Tahun akhir tidak boleh sebelum tahun awal.');
        }
        if ($data['level'] === 'pusat') {
            $data['id_wilayah'] = null;
        }

        return $data;
    }
}
