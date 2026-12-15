<?php

namespace App\Http\Controllers\Pengaturan;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Pengaturan\UserRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Pengaturan\UserService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends MasterDataController
{
    protected string $route = 'pengaturan.user';

    protected string|array $izin = 'user';

    protected function service(): MasterDataService
    {
        return app(UserService::class);
    }

    protected function request(): string
    {
        return UserRequest::class;
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'Manajemen User',
            'breadcrumb' => ['Pengaturan', 'Manajemen User'],
            'ukuran_modal' => 'mw-750px',
            'kolom' => [
                ['data' => 'username', 'judul' => 'Username', 'urut' => 'users.username', 'format' => 'kode'],
                ['data' => 'nama', 'judul' => 'Pegawai', 'urut' => 'pegawai_profil.nama', 'lebar' => '200px'],
                ['data' => 'unit_teks', 'judul' => 'Unit (TA aktif)', 'lebar' => '200px'],
                ['data' => 'role_teks', 'judul' => 'Role', 'lebar' => '200px'],
                ['data' => 'active', 'judul' => 'Status', 'format' => 'aktif', 'urut' => 'users.active'],
            ],
            'form' => [
                ['nama' => 'username', 'label' => 'Username', 'tipe' => 'text', 'wajib' => true, 'maks' => 50, 'lebar' => 6],
                ['nama' => 'password', 'label' => 'Password', 'tipe' => 'password', 'lebar' => 6,
                    'bantuan' => 'Wajib untuk akun baru (min. 8 karakter, huruf & angka). Saat mengubah: isi untuk mereset, kosongkan bila tidak diganti.'],
                ['nama' => 'id_pegawai_profil', 'label' => 'Pegawai', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.user.opsi-pegawai',
                    'bantuan' => 'Wajib untuk role tingkat SKPD (cakupan unit dibaca dari penempatan pegawai) dan untuk akun yang menyetujui dokumen.'],
                ['nama' => 'roles', 'label' => 'Role', 'tipe' => 'select-ajax-multi', 'sumber' => 'pengaturan.user.opsi-role'],
                ['nama' => 'active', 'label' => 'Aktif', 'tipe' => 'switch', 'bawaan' => true,
                    'bantuan' => 'Akun nonaktif tidak dapat login dan sesinya diputus. Untuk akun yang pernah dipakai, nonaktifkan alih-alih menghapus.'],
            ],
            'filter' => [
                ['nama' => 'role', 'label' => 'Semua role', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.user.opsi-role'],
                ['nama' => 'active', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => ['1' => 'Aktif', '0' => 'Nonaktif']],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        $p = $model->pegawaiProfil;

        return array_merge(parent::baris($model), [
            'nama' => $p ? $p->nama.($p->nip ? ' — '.$p->nip : '') : '-',
            'unit_teks' => $p?->pegawai->first()?->unit?->nama_unit ?? '-',
            'role_teks' => $model->roles->map(fn ($r) => UserService::namaRole($r->name))->implode(', ') ?: '-',
        ]);
    }

    protected function bolehBaris(Model $model): array
    {
        return ['edit' => true, 'delete' => ! $model->is(auth()->user())];
    }

    protected function nilaiForm(Model $model): array
    {
        return array_merge(parent::nilaiForm($model), [
            'password' => null,
            'roles' => $model->roles->pluck('name')->all(),
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        return [
            'id_pegawai_profil' => $model->pegawaiProfil ? app(UserService::class)->labelPegawai($model->pegawaiProfil) : null,
            'roles' => $model->roles->mapWithKeys(fn ($r) => [$r->name => UserService::namaRole($r->name)])->all(),
        ];
    }

    public function opsiPegawai(Request $request): JsonResponse
    {
        return response()->json(['results' => app(UserService::class)->opsiPegawai((string) $request->input('q', ''))]);
    }

    public function opsiRole(Request $request): JsonResponse
    {
        return response()->json(['results' => app(UserService::class)->opsiRole((string) $request->input('q', ''))]);
    }
}
