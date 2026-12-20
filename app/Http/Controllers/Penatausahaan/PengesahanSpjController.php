<?php

namespace App\Http\Controllers\Penatausahaan;

use Illuminate\Database\Eloquent\Model;

/** Langkah 12e: F11 Pengesahan SPJ (PPK-SKPD), daftar baca saja (bawaan: diajukan) dengan aksi alur yang sama dengan Daftar SPJ. */
class PengesahanSpjController extends SpjController
{
    protected string $route = 'penatausahaan.spj.pengesahan';

    protected function tampilan(): array
    {
        $t = parent::tampilan();
        $t['judul'] = 'Pengesahan SPJ';
        $t['breadcrumb'] = ['Penatausahaan Pengeluaran', 'Pengesahan SPJ'];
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
