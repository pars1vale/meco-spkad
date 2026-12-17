<?php

namespace App\Services\Penatausahaan;

use App\Models\Penatausahaan\JenisRkud;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Model;

/** Langkah 11a: jenis rekening kas umum daerah (mis. RKUD utama, penerimaan, pengeluaran). */
class JenisRkudService extends MasterDataService
{
    protected function model(): string
    {
        return JenisRkud::class;
    }

    public function kolomCari(): array
    {
        return ['kode_jenis_rkud', 'nama_jenis_rkud'];
    }

    public function urutDefault(): ?string
    {
        return 'kode_jenis_rkud';
    }

    public function label(Model $model): string
    {
        return $model->kode_jenis_rkud.' – '.$model->nama_jenis_rkud;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['kode_jenis_rkud'] = strtoupper(trim($data['kode_jenis_rkud']));
        $data['nama_jenis_rkud'] = trim($data['nama_jenis_rkud']);

        return $data;
    }
}
