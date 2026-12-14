<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Semua seeder idempoten: aman dijalankan ulang (php artisan db:seed).
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            ReferensiSistemSeeder::class,
            PangkatGolonganSeeder::class,
            SatuanSeeder::class,
            KelompokStandarHargaSeeder::class,
        ]);
    }
}
