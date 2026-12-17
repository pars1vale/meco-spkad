<?php

namespace App\Http\Controllers\Penatausahaan;

use Illuminate\Database\Eloquent\Model;

/** Langkah 12b: F04 Verifikasi SPP (PPK-SKPD), daftar baca saja (bawaan: menunggu) dengan aksi alur yang sama dengan Daftar SPP. */
class VerifikasiSppController extends SppController
{
    protected string $route = 'penatausahaan.spp.verifikasi';

    protected function tampilan(): array
    {
        $t = parent::tampilan();
        $t['judul'] = 'Verifikasi SPP';
        $t['breadcrumb'] = ['Penatausahaan Pengeluaran', 'Verifikasi SPP'];
        $t['baca_saja'] = true;
        $t['form'] = [];
        $t['filter'] = array_map(fn ($f) => $f['nama'] === 'status' ? ['bawaan' => 'menunggu'] + $f : $f, $t['filter']);
        unset($t['sebelum']);

        return $t;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => false, 'delete' => false];
    }
}
