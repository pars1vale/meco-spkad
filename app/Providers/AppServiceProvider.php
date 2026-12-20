<?php

namespace App\Providers;

use App\Models\User;
use App\Support\MenuSidebar;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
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

        $this->daftarkanRouteMasterData();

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
            'tbp' => \App\Models\Penatausahaan\Tbp::class,
            'sts' => \App\Models\Penatausahaan\Sts::class,
            'akpd' => \App\Models\Spd\Akpd::class,
            'penerimaan_pembiayaan' => \App\Models\Penatausahaan\PenerimaanPembiayaan::class,
        ]);
    }

    /**
     * Route::masterData('urusan', UrusanController::class, 'referensi.urusan', 'referensi')
     * → index, data, opsi, show, store, update, destroy, hapus-banyak dengan permission <izin>.view/create/edit/delete,
     * atau peta ['view' => ..., 'create' => ..., 'edit' => ..., 'delete' => ...].
     */
    private function daftarkanRouteMasterData(): void
    {
        Route::macro('masterData', function (string $uri, string $controller, string $nama, string|array $izin) {
            $p = fn (string $aksi) => 'permission:'.(is_array($izin) ? $izin[$aksi] : "$izin.$aksi");

            Route::prefix($uri)->name($nama.'.')->controller($controller)->group(function () use ($p) {
                Route::middleware($p('view'))->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('data', 'data')->name('data');
                    Route::get('opsi', 'opsi')->name('opsi');
                    Route::get('{id}', 'show')->whereNumber('id')->name('show');
                });
                Route::post('/', 'store')->middleware($p('create'))->name('store');
                Route::put('{id}', 'update')->whereNumber('id')->middleware($p('edit'))->name('update');
                Route::delete('{id}', 'destroy')->whereNumber('id')->middleware($p('delete'))->name('destroy');
                Route::post('hapus-banyak', 'bulkDestroy')->middleware($p('delete'))->name('bulk-destroy');
            });
        });
    }
}
