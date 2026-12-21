<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Menyaring config/menu.php untuk user: item tampil bila user punya salah satu permission-nya
 * dan route-nya terdaftar; grup tampil bila punya minimal satu anak yang tampil.
 */
class MenuSidebar
{
    /**
     * @return array<int, array{judul: string, ikon: ?string, anak: array<int, array{judul: string, url: string, aktif: bool}>, aktif: bool}>
     */
    public function untuk(?User $user, ?array $menu = null): array
    {
        if ($user === null) {
            return [];
        }

        $hasil = [];

        foreach ($menu ?? config('menu', []) as $grup) {
            $anak = [];

            foreach ($grup['anak'] ?? [] as $item) {
                if (! Route::has($item['route']) || ! $user->canAny((array) $item['permission'])) {
                    continue;
                }

                $anak[] = [
                    'judul' => $item['judul'],
                    'url' => route($item['route']),
                    'aktif' => request()->routeIs(...(array) ($item['aktif'] ?? $this->polaAktif($item['route']))),
                ];
            }

            if ($anak) {
                $hasil[] = [
                    'judul' => $grup['judul'],
                    'ikon' => $grup['ikon'] ?? null,
                    'anak' => $anak,
                    'aktif' => collect($anak)->contains('aktif', true),
                ];
            }
        }

        return $hasil;
    }

    /**
     * Pola route yang membuat item aktif:
     *  - route resource 'referensi.urusan.index' → 'referensi.urusan.*' (create/edit/rincian ikut aktif);
     *  - selain itu hanya route itu sendiri & turunannya: 'monitoring.sisa-pagu' → ['monitoring.sisa-pagu', 'monitoring.sisa-pagu.*']
     *    (bukan 'monitoring.*', yang membuat semua item segrup ikut aktif).
     *
     * @return list<string>
     */
    private function polaAktif(string $route): array
    {
        return str_ends_with($route, '.index') ? [substr($route, 0, -strlen('index')).'*'] : [$route, $route.'.*'];
    }
}
