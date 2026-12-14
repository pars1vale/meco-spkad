<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pembatasan data per unit. Permission menentukan AKSI; scope ini menentukan unit mana yang terlihat.
 * User dengan permission 'data.semua-unit' melihat semua unit; selainnya hanya unit tempat ia
 * ditempatkan (pegawai aktif tahun berjalan) beserta sub unitnya.
 *
 *   Spp::aksesUnit()->get();
 *
 * Model yang kolom unitnya bukan 'id_unit' meng-override kolomAksesUnit().
 */
trait HasAksesUnit
{
    public function scopeAksesUnit(Builder $query, ?User $user = null): Builder
    {
        $user ??= auth()->user();

        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->aksesSemuaUnit()) {
            return $query;
        }

        return $query->whereIn($this->qualifyColumn($this->kolomAksesUnit()), $user->unitIdsAkses());
    }

    public function kolomAksesUnit(): string
    {
        return 'id_unit';
    }
}
