<?php

namespace App\Services\Pengaturan;

use App\Exceptions\AturanBisnisException;
use App\Models\Kepegawaian\PegawaiProfil;
use App\Models\User;
use App\Services\MasterData\MasterDataService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/**
 * Akun login: username, password, aktif/nonaktif, tautan ke pegawai, role.
 *
 * Aturan:
 *  - satu pegawai hanya satu akun
 *  - role tanpa permission data.semua-unit (role tingkat SKPD) wajib tertaut ke pegawai: cakupan unit
 *    dibaca dari penempatan pegawai
 *  - role super-admin hanya dapat diberikan oleh super-admin
 *  - tidak dapat menonaktifkan / menghapus / mencabut super-admin akun sendiri, dan super-admin aktif
 *    terakhir tidak dapat dihilangkan
 */
class UserService extends MasterDataService
{
    protected function model(): string
    {
        return User::class;
    }

    public function kolomCari(): array
    {
        return ['users.username', 'pegawai_profil.nama', 'pegawai_profil.nip'];
    }

    public function urutDefault(): ?string
    {
        return 'users.username';
    }

    public function query(array $filter = []): Builder
    {
        return User::query()
            ->select('users.*')
            ->leftJoin('pegawai_profil', 'pegawai_profil.id', '=', 'users.id_pegawai_profil')
            ->with([
                'roles',
                'pegawaiProfil.pegawai' => fn ($q) => $q->where('tahun_anggaran', $this->tahun())->where('status', 'aktif')->with('unit'),
            ])
            ->when($filter['role'] ?? null, fn ($q, $v) => $q->whereHas('roles', fn ($r) => $r->where('name', $v)))
            ->when(isset($filter['active']) && $filter['active'] !== '', fn ($q) => $q->where('users.active', (bool) $filter['active']));
    }

    public function label(Model $model): string
    {
        return $model->username.($model->pegawaiProfil ? ' ('.$model->pegawaiProfil->nama.')' : '');
    }

    public static function namaRole(string $role): string
    {
        return RolePermissionSeeder::ROLES[$role] ?? $role;
    }

    /** Pilihan pegawai untuk ditautkan: profil yang belum punya akun. */
    public function opsiPegawai(string $kata): Collection
    {
        return PegawaiProfil::query()
            ->whereDoesntHave('user')
            ->when($kata !== '', fn ($q) => $q->where(fn ($w) => $w->where('nama', 'like', '%'.addcslashes($kata, '%_\\').'%')
                ->orWhere('nip', 'like', '%'.addcslashes($kata, '%_\\').'%')))
            ->with(['pegawai' => fn ($q) => $q->where('tahun_anggaran', $this->tahun())->with('unit')])
            ->orderBy('nama')
            ->limit(30)
            ->get()
            ->map(fn (PegawaiProfil $p) => ['id' => $p->id, 'text' => $this->labelPegawai($p)]);
    }

    public function labelPegawai(PegawaiProfil $p): string
    {
        $unit = $p->relationLoaded('pegawai') ? $p->pegawai->first()?->unit?->nama_unit : null;

        return $p->nama.($p->nip ? ' — '.$p->nip : '').($unit ? ' · '.$unit : '');
    }

    /** Pilihan role (select2). */
    public function opsiRole(string $kata): Collection
    {
        return Role::query()->orderBy('id')->get()
            ->map(fn (Role $r) => ['id' => $r->name, 'text' => self::namaRole($r->name)])
            ->filter(fn ($r) => $kata === '' || stripos($r['text'].' '.$r['id'], $kata) !== false)
            ->values();
    }

    protected function siapkan(array $data, Model $model): array
    {
        $aktor = auth()->user();
        $roles = array_values(array_unique($data['roles'] ?? []));
        $data['roles'] = $roles;

        if (blank($data['password'] ?? null)) {
            if (! $model->exists) {
                throw new AturanBisnisException('Password wajib diisi untuk akun baru.');
            }
            unset($data['password']);
        }

        if (! empty($data['id_pegawai_profil'])) {
            $lain = User::query()->where('id_pegawai_profil', $data['id_pegawai_profil'])
                ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))->first();
            if ($lain) {
                throw new AturanBisnisException("Pegawai ini sudah memiliki akun \"{$lain->username}\".");
            }
        } else {
            $data['id_pegawai_profil'] = null;
        }

        $superAdmin = RolePermissionSeeder::SUPER_ADMIN;
        $jadiSuperAdmin = in_array($superAdmin, $roles, true);
        $dulunyaSuperAdmin = $model->exists && $model->hasRole($superAdmin);

        if ($jadiSuperAdmin && ! $dulunyaSuperAdmin && ! $aktor?->hasRole($superAdmin)) {
            throw new AturanBisnisException('Role Super Admin hanya dapat diberikan oleh Super Admin.');
        }

        // role tingkat SKPD: cakupan unit dari penempatan pegawai
        if ($data['id_pegawai_profil'] === null && ! $jadiSuperAdmin) {
            $perluPegawai = Role::query()->whereIn('name', $roles)->with('permissions')->get()
                ->reject(fn (Role $r) => $r->permissions->contains('name', 'data.semua-unit'))
                ->map(fn (Role $r) => self::namaRole($r->name));
            if ($perluPegawai->isNotEmpty()) {
                throw new AturanBisnisException('Role '.$perluPegawai->implode(', ').' membutuhkan tautan ke pegawai: cakupan unit dibaca dari penempatan pegawai.');
            }
        }

        if ($model->exists && $model->is($aktor)) {
            if (! $data['active']) {
                throw new AturanBisnisException('Anda tidak dapat menonaktifkan akun sendiri.');
            }
            if ($dulunyaSuperAdmin && ! $jadiSuperAdmin) {
                throw new AturanBisnisException('Anda tidak dapat mencabut role Super Admin dari akun sendiri.');
            }
        }

        if ($dulunyaSuperAdmin && (! $jadiSuperAdmin || ! $data['active']) && $this->superAdminAktifLain($model) === 0) {
            throw new AturanBisnisException('Harus ada minimal satu akun Super Admin yang aktif.');
        }

        return $data;
    }

    protected function setelahSimpan(Model $model, array $data): void
    {
        $model->syncRoles($data['roles']);
    }

    protected function cekHapus(Model $model): void
    {
        if ($model->is(auth()->user())) {
            throw new AturanBisnisException('Anda tidak dapat menghapus akun sendiri.');
        }
        if ($model->hasRole(RolePermissionSeeder::SUPER_ADMIN) && $model->active && $this->superAdminAktifLain($model) === 0) {
            throw new AturanBisnisException('Harus ada minimal satu akun Super Admin yang aktif.');
        }
    }

    private function superAdminAktifLain(Model $model): int
    {
        return User::role(RolePermissionSeeder::SUPER_ADMIN)->where('active', true)->whereKeyNot($model->getKey())->count();
    }
}
