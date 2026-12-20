<?php

namespace App\Http\Controllers\Penatausahaan;

/** Langkah 12g4: P04 Daftar STS pengembalian (bendahara pengeluaran): sisa UP, sisa TU, contra pos. Rincian & aksi di StsController. */
class StsPengembalianController extends StsController
{
    protected string $route = 'penatausahaan.sts-pengembalian';

    protected string $kelompok = 'pengembalian';

    /** Tidak ada permission sts-pengembalian.delete: hapus draft mengikuti sts-pengembalian.edit. */
    public const IZIN = ['view' => 'sts-pengembalian.view', 'create' => 'sts-pengembalian.create', 'edit' => 'sts-pengembalian.edit', 'delete' => 'sts-pengembalian.edit'];

    protected string|array $izin = self::IZIN;

    protected function tampilan(): array
    {
        $t = parent::tampilan();
        $t['judul'] = 'STS Pengembalian';
        $t['breadcrumb'] = ['Penatausahaan Pengeluaran', 'STS Pengembalian'];

        return $t;
    }
}
