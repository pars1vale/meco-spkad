<?php

namespace App\Http\Controllers\Spd;

use Illuminate\Database\Eloquent\Model;

/** Langkah 10: F20 Otorisasi SPD, daftar baca saja (bawaan: diajukan) dengan aksi alur yang sama dengan Daftar SPD. */
class OtorisasiSpdController extends SpdController
{
    protected string $route = 'spd.otorisasi';

    protected function tampilan(): array
    {
        $t = parent::tampilan();
        $t['judul'] = 'Otorisasi SPD';
        $t['breadcrumb'] = ['SPD', 'Otorisasi SPD'];
        $t['baca_saja'] = true;
        $t['form'] = [];
        $t['filter'] = array_map(fn ($f) => $f['nama'] === 'status' ? ['bawaan' => 'diajukan'] + $f : $f, $t['filter']);
        unset($t['sebelum']);

        return $t;
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => false, 'delete' => false];
    }
}
