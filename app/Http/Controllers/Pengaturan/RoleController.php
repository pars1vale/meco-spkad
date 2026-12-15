<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Pengaturan\RoleRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Pengaturan\RoleService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Daftar role (data master generik) + halaman atur permission per role. */
class RoleController extends MasterDataController
{
    protected string $route = 'pengaturan.role';

    protected string|array $izin = 'role';

    protected function service(): MasterDataService
    {
        return app(RoleService::class);
    }

    protected function request(): string
    {
        return RoleRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Role & Permission',
            'breadcrumb' => ['Pengaturan', 'Role & Permission'],
            'aksi' => [
                'permission' => ['label' => 'Atur permission', 'ikon' => 'ki-key', 'tautan' => true],
            ],
            'kolom' => [
                ['data' => 'name', 'judul' => 'Kode Role', 'urut' => 'roles.name', 'format' => 'kode'],
                ['data' => 'nama', 'judul' => 'Nama'],
                ['data' => 'permission_teks', 'judul' => 'Permission', 'urut' => 'permissions_count'],
                ['data' => 'users_count', 'judul' => 'User', 'format' => 'angka', 'urut' => 'users_count'],
                ['data' => 'sistem', 'judul' => 'Role Sistem', 'format' => 'ya'],
            ],
            'form' => [
                ['nama' => 'name', 'label' => 'Kode role', 'tipe' => 'text', 'wajib' => true, 'maks' => 50,
                    'bantuan' => 'Huruf kecil & tanda hubung. Kode role sistem tidak dapat diubah. Permission diatur setelah disimpan (ikon kunci).'],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'nama' => $this->service()->label($model),
            'permission_teks' => RoleService::superAdmin($model) ? 'Semua (otomatis)' : $model->permissions_count.' permission',
            'sistem' => RoleService::sistem($model),
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        return auth()->user()->can('role.edit') && ! RoleService::superAdmin($model)
            ? ['permission' => route('pengaturan.role.permission', $model->id)]
            : [];
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => ! RoleService::sistem($model), 'delete' => ! RoleService::sistem($model) && $model->users_count === 0];
    }

    public function permission(int $id): View
    {
        $service = app(RoleService::class);
        $role = $service->cari($id);
        abort_if(RoleService::superAdmin($role), 404);

        return view('pengaturan.role.permission', [
            'role' => $role,
            'nama' => $service->label($role),
            'kelompok' => $service->kelompokPermission(),
            'dimiliki' => $role->permissions()->pluck('name')->all(),
            'sistem' => RoleService::sistem($role),
        ]);
    }

    public function simpanPermission(Request $request, int $id): JsonResponse
    {
        $nama = $request->validate(['permissions' => 'present|array', 'permissions.*' => 'string'])['permissions'];
        $service = app(RoleService::class);
        $role = $service->cari($id);
        $service->aturPermission($role, $nama);

        return response()->json(['message' => 'Permission role "'.$service->label($role).'" disimpan ('.count($nama).' permission).']);
    }
}
