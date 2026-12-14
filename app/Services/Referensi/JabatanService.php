<?php

namespace App\Services\Referensi;

use App\Exceptions\AturanBisnisException;
use App\Models\Referensi\Jabatan;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Model;

/** Jabatan pengelola keuangan. Jabatan sistem (Jabatan::SISTEM) hanya boleh diganti namanya. */
class JabatanService extends MasterDataService
{
    protected function model(): string
    {
        return Jabatan::class;
    }

    public function kolomCari(): array
    {
        return ['kode', 'nama_jabatan'];
    }

    public function urutDefault(): ?string
    {
        return 'id';
    }

    public function label(Model $model): string
    {
        return $model->nama_jabatan;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['kode'] = strtoupper(trim($data['kode'] ?? $model->kode));

        if ($model->exists && isset(Jabatan::SISTEM[$model->kode]) && $data['kode'] !== $model->kode) {
            throw new AturanBisnisException("Kode jabatan sistem \"{$model->kode}\" tidak dapat diubah.");
        }

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        if (isset(Jabatan::SISTEM[$model->kode])) {
            throw new AturanBisnisException("Jabatan sistem \"{$model->nama_jabatan}\" tidak dapat dihapus.");
        }
    }
}
