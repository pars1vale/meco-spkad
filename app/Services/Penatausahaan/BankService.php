<?php

namespace App\Services\Penatausahaan;

use App\Models\Penatausahaan\Bank;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Model;

/**
 * Langkah 11a: master bank (lintas tahun). Dipakai RKUD, rekening SKPD, dan rekening pihak ketiga.
 * Bank yang masih dirujuk tidak dapat dihapus (dijaga foreign key).
 */
class BankService extends MasterDataService
{
    protected function model(): string
    {
        return Bank::class;
    }

    public function kolomCari(): array
    {
        return ['kode_bank', 'nama_bank'];
    }

    public function urutDefault(): ?string
    {
        return 'nama_bank';
    }

    public function label(Model $model): string
    {
        return $model->kode_bank.' – '.$model->nama_bank;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['kode_bank'] = strtoupper(trim($data['kode_bank']));
        $data['nama_bank'] = trim($data['nama_bank']);

        return $data;
    }
}
