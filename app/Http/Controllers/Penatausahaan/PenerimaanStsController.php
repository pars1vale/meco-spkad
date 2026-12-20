<?php

namespace App\Http\Controllers\Penatausahaan;

use App\Services\MasterData\MasterDataService;
use App\Services\Penatausahaan\StsService;
use Illuminate\Database\Eloquent\Model;

/** Langkah 12g3: P03 Penerimaan Kas (Kuasa BUD) — antrian STS semua jenis & SKPD, bawaan status diajukan; terima / tolak. */
class PenerimaanStsController extends StsController
{
    protected string $route = 'penatausahaan.sts.penerimaan';

    protected function service(): MasterDataService
    {
        return $this->sts();
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Penerimaan Kas (STS)',
            'breadcrumb' => ['Penatausahaan Penerimaan', 'Penerimaan Kas (BUD)'],
            'baca_saja' => true,
            'aksi' => $this->aksiTampil(),
            'kolom' => $this->kolom(),
            'form' => [],
            'filter' => array_map(fn ($f) => $f['nama'] === 'status' ? ['bawaan' => 'diajukan'] + $f : $f, $this->filter(StsService::JENIS)),
        ];
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => false, 'delete' => false];
    }
}
