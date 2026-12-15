<?php

namespace App\Services\Penganggaran;

use App\Models\Penganggaran\RkaPembiayaan;
use Illuminate\Database\Eloquent\Builder;

/** RKA pembiayaan: penerimaan (6.1) dan pengeluaran (6.2), dibedakan dari kode akun. */
class RkaPembiayaanService extends RkaNonBelanjaService
{
    public const ARAH = ['penerimaan' => '6.1.', 'pengeluaran' => '6.2.'];

    protected function model(): string
    {
        return RkaPembiayaan::class;
    }

    protected function jenisAkun(): string
    {
        return 'pembiayaan';
    }

    public function query(array $filter = []): Builder
    {
        return parent::query($filter)
            ->when(self::ARAH[$filter['arah'] ?? ''] ?? null, fn ($q, $awal) => $q->where('akun.kode_akun', 'like', $awal.'%'));
    }

    public function queryAkun(int $tahun): Builder
    {
        return parent::queryAkun($tahun)->where(fn ($q) => $q->where('kode_akun', 'like', '6.1.%')->orWhere('kode_akun', 'like', '6.2.%'));
    }

    protected function pesanAkun(): string
    {
        return 'Akun harus akun pembiayaan level 6 (penerimaan 6.1 atau pengeluaran 6.2) yang aktif pada TA jadwal.';
    }

    public static function arah(string $kodeAkun): string
    {
        return str_starts_with($kodeAkun, '6.2.') ? 'Pengeluaran' : 'Penerimaan';
    }
}
