<?php

namespace App\Services\Penjadwalan;

use App\Exceptions\AturanBisnisException;
use App\Models\Penjadwalan\PeriodeRpjmd;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Model;

/** Periode RPJMD 5 tahunan; periode tidak boleh beririsan. */
class PeriodeRpjmdService extends MasterDataService
{
    protected function model(): string
    {
        return PeriodeRpjmd::class;
    }

    public function kolomCari(): array
    {
        return ['tahun_awal', 'tahun_akhir'];
    }

    public function urutDefault(): ?string
    {
        return 'tahun_awal';
    }

    public function label(Model $model): string
    {
        return "RPJMD {$model->tahun_awal}–{$model->tahun_akhir}";
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['tahun_akhir'] = $data['tahun_awal'] + 4;

        $beririsan = PeriodeRpjmd::query()
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))
            ->where('tahun_awal', '<=', $data['tahun_akhir'])
            ->where('tahun_akhir', '>=', $data['tahun_awal'])
            ->first();

        if ($beririsan) {
            throw new AturanBisnisException("Periode {$data['tahun_awal']}–{$data['tahun_akhir']} beririsan dengan ".$this->label($beririsan).'.');
        }

        return $data;
    }
}
