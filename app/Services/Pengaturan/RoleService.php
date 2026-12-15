<?php

namespace App\Services\Pengaturan;

use App\Exceptions\AturanBisnisException;
use App\Services\MasterData\MasterDataService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role Spatie & permission-nya.
 *
 * Aturan:
 *  - role sistem (RolePermissionSeeder::ROLES) tidak dapat diganti nama / dihapus
 *  - super-admin tidak diberi permission (semua akses lewat Gate::before), jadi permission-nya tidak diatur
 *  - role yang masih dipakai user tidak dapat dihapus
 * Catatan: menjalankan ulang RolePermissionSeeder menyamakan kembali permission role sistem dengan matriks §6.
 */
class RoleService extends MasterDataService
{
    protected function model(): string
    {
        return Role::class;
    }

    public function kolomCari(): array
    {
        return ['roles.name'];
    }

    public function urutDefault(): ?string
    {
        return 'roles.id';
    }

    public function query(array $filter = []): Builder
    {
        return Role::query()->where('guard_name', 'web')->withCount(['permissions', 'users']);
    }

    public function label(Model $model): string
    {
        return UserService::namaRole($model->name);
    }

    public static function sistem(Role $role): bool
    {
        return array_key_exists($role->name, RolePermissionSeeder::ROLES);
    }

    public static function superAdmin(Role $role): bool
    {
        return $role->name === RolePermissionSeeder::SUPER_ADMIN;
    }

    /**
     * Permission dikelompokkan per awalan (spp.view → spp), urut seperti matriks seeder.
     *
     * @return Collection<string, Collection<int, Permission>>
     */
    public function kelompokPermission(): Collection
    {
        $urutan = array_flip(array_keys(RolePermissionSeeder::MATRIKS));

        return Permission::query()->where('guard_name', 'web')->get()
            ->sortBy(fn (Permission $p) => $urutan[$p->name] ?? PHP_INT_MAX)
            ->groupBy(fn (Permission $p) => explode('.', $p->name)[0]);
    }

    /** @param  array<int, string>  $nama */
    public function aturPermission(Role $role, array $nama): void
    {
        if (self::superAdmin($role)) {
            throw new AturanBisnisException('Super Admin selalu memiliki semua akses; permission-nya tidak diatur.');
        }

        $ada = Permission::query()->where('guard_name', 'web')->whereIn('name', $nama)->pluck('name');
        if ($ada->count() !== count(array_unique($nama))) {
            throw new AturanBisnisException('Ada permission yang tidak dikenal.');
        }

        DB::transaction(fn () => $role->syncPermissions($ada->all()));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Role Spatie memakai $guarded (bukan $fillable), jadi kolom diisi langsung di sini. */
    public function simpan(array $data, ?Model $model = null): Model
    {
        $model ??= new Role;

        if ($model->exists && self::sistem($model) && $data['name'] !== $model->name) {
            throw new AturanBisnisException('Nama role sistem tidak dapat diubah.');
        }

        $model->forceFill(['name' => $data['name'], 'guard_name' => 'web'])->save();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $model;
    }

    protected function cekHapus(Model $model): void
    {
        if (self::sistem($model)) {
            throw new AturanBisnisException('Role sistem "'.$this->label($model).'" tidak dapat dihapus.');
        }
        if ($model->users()->exists()) {
            throw new AturanBisnisException('Role "'.$model->name.'" masih dipakai oleh user; cabut role dari user terlebih dahulu.');
        }
    }

    public function hapus(Model $model): void
    {
        parent::hapus($model);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
