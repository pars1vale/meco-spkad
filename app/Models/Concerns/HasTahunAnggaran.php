<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Scope tahun anggaran. Default: tahun yang dipilih user di sesi (middleware tahun.anggaran).
 *
 *   Unit::tahun()->get();        // tahun di sesi
 *   Unit::tahun(2027)->get();
 */
trait HasTahunAnggaran
{
    public function scopeTahun(Builder $query, ?int $tahun = null): Builder
    {
        return $query->where($this->qualifyColumn('tahun_anggaran'), $tahun ?? (int) session('tahun_anggaran'));
    }
}
