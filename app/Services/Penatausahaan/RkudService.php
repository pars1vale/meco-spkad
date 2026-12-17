<?php

namespace App\Services\Penatausahaan;

use App\Models\Penatausahaan\Rkud;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Langkah 11a: rekening kas umum daerah (sumber dana SP2D, dipilih saat penerbitan SP2D di langkah 12d).
 * Nomor rekening unik; spasi dibuang.
 */
class RkudService extends MasterDataService
{
    protected function model(): string
    {
        return Rkud::class;
    }

    public function kolomCari(): array
    {
        return ['rkud.nama_rekening', 'rkud.nomor_rekening', 'bank.nama_bank'];
    }

    public function urutDefault(): ?string
    {
        return 'rkud.nama_rekening';
    }

    public function query(array $filter = []): Builder
    {
        return Rkud::query()->select('rkud.*')
            ->join('bank', 'bank.id', '=', 'rkud.id_bank')
            ->with(['bank', 'jenisRkud'])
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('rkud.id_jenis_rkud', $v))
            ->when($filter['bank'] ?? null, fn ($q, $v) => $q->where('rkud.id_bank', $v));
    }

    public function label(Model $model): string
    {
        return $model->nama_rekening.' – '.$model->bank->nama_bank.' '.$model->nomor_rekening;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['nomor_rekening'] = preg_replace('/\s+/', '', $data['nomor_rekening']);
        $data['nama_rekening'] = trim($data['nama_rekening']);

        return $data;
    }
}
