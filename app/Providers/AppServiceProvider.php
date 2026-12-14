<?php

namespace App\Providers;

use App\Models\User;
use App\Support\MenuSidebar;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        require_once app_path('Helpers/helpers.php');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // super-admin lolos semua pengecekan permission (role ini sengaja tidak diberi permission di seeder).
        Gate::before(fn ($user, string $ability) => $user->hasRole('super-admin') ? true : null);

        // Cakupan data per unit: @can('akses-unit', $spp->id_unit) / Gate::authorize('akses-unit', $idUnit)
        Gate::define('akses-unit', fn (User $user, ?int $idUnit) => $user->bolehAksesUnit($idUnit));

        // Sidebar berbasis permission (config/menu.php)
        View::composer('layouts.sidebar', fn ($view) => $view->with('menuSidebar', app(MenuSidebar::class)->untuk(auth()->user())));

        // Nilai dokumen_type di approval_log & dokumen_penandatangan (enum di DB) -> model.
        // morphMap (bukan enforceMorphMap) agar model lain, mis. User di tabel Spatie, tetap memakai nama kelas.
        Relation::morphMap([
            'sub_keg_bl' => \App\Models\Penganggaran\SubKegBl::class,
            'rka_pendapatan' => \App\Models\Penganggaran\RkaPendapatan::class,
            'rka_pembiayaan' => \App\Models\Penganggaran\RkaPembiayaan::class,
            'dpa' => \App\Models\Dpa\Dpa::class,
            'spd' => \App\Models\Spd\Spd::class,
            'spp' => \App\Models\Penatausahaan\Spp::class,
            'spm' => \App\Models\Penatausahaan\Spm::class,
            'sp2d' => \App\Models\Penatausahaan\Sp2d::class,
            'spj' => \App\Models\Penatausahaan\Spj::class,
        ]);
    }
}
