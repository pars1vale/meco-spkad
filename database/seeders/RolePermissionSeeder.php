<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role & permission sesuai docs/RENCANA_MENU_FITUR_ROLE.md §2 dan §6.
 * super-admin tidak diberi permission: semua akses lewat Gate::before (AppServiceProvider).
 * Idempoten: permission & role memakai firstOrCreate; permission per role di-sync ulang sesuai matriks.
 */
class RolePermissionSeeder extends Seeder
{
    public const SUPER_ADMIN = 'super-admin';

    /** @var array<string, string> kode role => nama tampilan */
    public const ROLES = [
        'super-admin' => 'Super Admin',
        'admin-anggaran' => 'Admin Anggaran (BKAD)',
        'tapd' => 'Tim Anggaran (TAPD)',
        'bud' => 'PPKD / BUD',
        'kuasa-bud' => 'Kuasa BUD',
        'penyusun-spd' => 'Penyusun SPD',
        'pa-kpa' => 'PA / KPA',
        'ppk-skpd' => 'PPK-SKPD',
        'operator-skpd' => 'Operator SKPD',
        'bendahara-pengeluaran' => 'Bendahara Pengeluaran',
        'bendahara-penerimaan' => 'Bendahara Penerimaan',
        'pptk' => 'PPTK',
        'pimpinan' => 'Pimpinan / Pemantau',
    ];

    /**
     * permission => role yang memilikinya (selain super-admin).
     * Dihasilkan dari tabel §6 dokumen rencana; ubah dokumen dan array ini bersamaan.
     *
     * @var array<string, array<int, string>>
     */
    public const MATRIKS = [

        // Cakupan
        'data.semua-unit' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pimpinan'],

        // Dashboard
        'dashboard.view' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan', 'bendahara-penerimaan'],
        'penatausahaan.view' => ['bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan', 'bendahara-penerimaan'],

        // Penganggaran
        'renja.view' => ['admin-anggaran', 'tapd', 'bud', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'pptk', 'pimpinan'],
        'renja.create' => ['operator-skpd'],
        'renja.edit' => ['operator-skpd'],
        'renja.delete' => ['operator-skpd'],
        'renja.set-pagu' => ['tapd'],
        'renja.ajukan' => ['pa-kpa'],
        'renja.verifikasi' => ['tapd'],
        'rka-belanja.view' => ['admin-anggaran', 'tapd', 'bud', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'pptk', 'pimpinan'],
        'rka-belanja.create' => ['operator-skpd'],
        'rka-belanja.edit' => ['operator-skpd'],
        'rka-belanja.delete' => ['operator-skpd'],
        'rka-belanja.ajukan' => ['pa-kpa'],
        'rka-belanja.verifikasi' => ['tapd'],
        'rak.view' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan'],
        'rak.edit' => ['operator-skpd'],
        'rka-pendapatan.view' => ['admin-anggaran', 'tapd', 'bud', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'pimpinan'],
        'rka-pendapatan.create' => ['operator-skpd'],
        'rka-pendapatan.edit' => ['operator-skpd'],
        'rka-pendapatan.delete' => ['operator-skpd'],
        'rka-pendapatan.ajukan' => ['pa-kpa'],
        'rka-pendapatan.verifikasi' => ['tapd'],
        'rka-pembiayaan.view' => ['admin-anggaran', 'tapd', 'bud', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'pimpinan'],
        'rka-pembiayaan.create' => ['operator-skpd'],
        'rka-pembiayaan.edit' => ['operator-skpd'],
        'rka-pembiayaan.delete' => ['operator-skpd'],
        'rka-pembiayaan.ajukan' => ['pa-kpa'],
        'rka-pembiayaan.verifikasi' => ['tapd'],
        'penetapan.tetapkan' => ['tapd'],
        'rka.cetak' => ['admin-anggaran', 'tapd', 'bud', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'pptk', 'pimpinan'],

        // DPA
        'dpa.view' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan', 'bendahara-penerimaan'],
        'dpa.generate' => ['admin-anggaran'],
        'dpa.ajukan' => ['pa-kpa'],
        'dpa.verifikasi' => ['tapd'],
        'dpa.sahkan' => ['bud'],
        'dpa.kunci' => ['bud'],
        'dpa.cetak' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan'],

        // SPD
        // Penatausahaan Pembiayaan (langkah 12h): Kuasa BUD mencatat, BUD mengesahkan
        'penerimaan-pembiayaan.view' => ['bud', 'kuasa-bud', 'pimpinan'],
        'penerimaan-pembiayaan.create' => ['kuasa-bud'],
        'penerimaan-pembiayaan.edit' => ['kuasa-bud'],
        'penerimaan-pembiayaan.ajukan' => ['kuasa-bud'],
        'penerimaan-pembiayaan.sahkan' => ['bud'],
        'monitoring-pembiayaan.view' => ['bud', 'kuasa-bud', 'pimpinan'],

        // AKPD (langkah 12i): hanya Kuasa BUD / BUD
        'akpd.view' => ['bud', 'kuasa-bud', 'penyusun-spd', 'pimpinan'],
        'akpd.buka' => ['bud', 'kuasa-bud'],
        'akpd.edit' => ['bud', 'kuasa-bud'],
        'akpd.kunci' => ['bud', 'kuasa-bud'],
        'akpd.validasi' => ['bud'],
        'kebijakan-spd.view' => ['bud', 'kuasa-bud', 'penyusun-spd', 'pimpinan'],
        'kebijakan-spd.edit' => ['bud'],
        'spd.view' => ['bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan'],
        'spd.create' => ['penyusun-spd'],
        'spd.edit' => ['penyusun-spd'],
        'spd.ajukan' => ['penyusun-spd'],
        'spd.otorisasi' => ['bud', 'kuasa-bud'],
        'spd.batal' => ['bud'],
        'spd.cetak' => ['bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran'],

        // SPP
        'spp.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan'],
        'spp.create' => ['bendahara-pengeluaran'],
        'spp.edit' => ['bendahara-pengeluaran'],
        'spp.delete' => ['bendahara-pengeluaran'],
        'spp.ajukan' => ['bendahara-pengeluaran'],
        'spp.verifikasi' => ['ppk-skpd'],
        'spp.batal' => ['pa-kpa', 'bendahara-pengeluaran'],
        'spp.cetak' => ['kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pptk'],

        // SPM
        'spm.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pimpinan'],
        'spm.create' => ['ppk-skpd'],
        'spm.edit' => ['ppk-skpd'],
        'spm.kirim-bud' => ['pa-kpa'],
        'spm.kembalikan' => ['pa-kpa'],
        'spm.batal' => ['pa-kpa', 'ppk-skpd'],
        'spm.terima-bud' => ['bud', 'kuasa-bud'],
        'spm.cetak' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran'],

        // SP2D
        'sp2d.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pimpinan'],
        'sp2d.terbitkan' => ['kuasa-bud'],
        'sp2d.cairkan' => ['kuasa-bud'],
        'sp2d.batal' => ['bud', 'kuasa-bud'],
        'sp2d.cetak' => ['bud', 'kuasa-bud', 'pa-kpa', 'bendahara-pengeluaran'],

        // SPJ
        'spj.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pimpinan'],
        'spj.create' => ['bendahara-pengeluaran'],
        'spj.edit' => ['bendahara-pengeluaran'],
        'spj.ajukan' => ['bendahara-pengeluaran'],
        'spj.sahkan' => ['ppk-skpd'],
        'spj.cetak' => ['pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran'],

        // Penatausahaan Penerimaan (langkah 12g)
        'tbp.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-penerimaan', 'pimpinan'],
        'tbp.create' => ['bendahara-penerimaan'],
        'tbp.edit' => ['bendahara-penerimaan'],
        'tbp.terbitkan' => ['bendahara-penerimaan'],
        'tbp.batal' => ['pa-kpa', 'bendahara-penerimaan'],
        'sts.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'bendahara-penerimaan', 'pimpinan'],
        'sts.create' => ['bendahara-penerimaan'],
        'sts.edit' => ['bendahara-penerimaan'],
        'sts.ajukan' => ['bendahara-penerimaan'],
        'sts-pengembalian.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pimpinan'],
        'sts-pengembalian.create' => ['bendahara-pengeluaran'],
        'sts-pengembalian.edit' => ['bendahara-pengeluaran'],
        'sts-pengembalian.ajukan' => ['bendahara-pengeluaran'],
        'sts.terima' => ['kuasa-bud'],
        'monitoring-pendapatan.view' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'bendahara-penerimaan', 'pimpinan'],

        // Data Penatausahaan
        'pihak-ketiga.view' => ['kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pptk'],
        'pihak-ketiga.create' => ['bendahara-pengeluaran', 'pptk'],
        'pihak-ketiga.edit' => ['bendahara-pengeluaran', 'pptk'],
        'pihak-ketiga.delete' => [],
        'kontrak.view' => ['kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pptk'],
        'kontrak.create' => ['ppk-skpd'],
        'kontrak.edit' => ['ppk-skpd'],
        'kontrak.delete' => [],
        'rekening-skpd.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'bendahara-penerimaan'],
        'rekening-skpd.edit' => ['bud'],
        'besaran-up.view' => ['bud', 'kuasa-bud', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran'],
        'besaran-up.edit' => ['bud'],
        'kas-daerah.view' => ['bud', 'kuasa-bud'],
        'kas-daerah.edit' => ['bud'],

        // Monitoring & Laporan
        'monitoring-pagu.view' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan'],
        'laporan-anggaran.view' => ['admin-anggaran', 'tapd', 'bud', 'pa-kpa', 'operator-skpd', 'pimpinan'],
        'laporan-penatausahaan.view' => ['bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'bendahara-pengeluaran', 'pimpinan', 'bendahara-penerimaan'],

        // Penjadwalan
        'jadwal.view' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan', 'bendahara-penerimaan'],
        'jadwal.create' => ['admin-anggaran'],
        'jadwal.edit' => ['admin-anggaran'],
        'jadwal.delete' => ['admin-anggaran'],
        'jadwal.ubah-status' => ['admin-anggaran', 'tapd'],
        'jadwal.perpanjangan-unit' => ['admin-anggaran', 'tapd'],
        'jadwal.set-dpa-aktif' => ['bud'],
        'dokumen-penetapan.view' => ['admin-anggaran', 'tapd', 'bud', 'pa-kpa', 'pimpinan'],
        'dokumen-penetapan.edit' => ['admin-anggaran'],

        // Referensi & Standar Harga
        'referensi.view' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan', 'bendahara-penerimaan'],
        'standar-harga.view' => ['admin-anggaran', 'tapd', 'bud', 'kuasa-bud', 'penyusun-spd', 'pa-kpa', 'ppk-skpd', 'operator-skpd', 'bendahara-pengeluaran', 'pptk', 'pimpinan'],
        'referensi.create' => ['admin-anggaran'],
        'referensi.edit' => ['admin-anggaran'],
        'referensi.delete' => ['admin-anggaran'],
        'referensi.import' => ['admin-anggaran'],
        'standar-harga.create' => ['admin-anggaran'],
        'standar-harga.edit' => ['admin-anggaran'],
        'standar-harga.delete' => ['admin-anggaran'],
        'standar-harga.import' => ['admin-anggaran'],

        // Pengaturan
        'unit.view' => ['admin-anggaran', 'tapd', 'bud', 'pimpinan'],
        'unit.create' => ['admin-anggaran'],
        'unit.edit' => ['admin-anggaran'],
        'unit.delete' => ['admin-anggaran'],
        'pegawai.view' => ['admin-anggaran', 'pa-kpa'],
        'pegawai.create' => ['admin-anggaran'],
        'pegawai.edit' => ['admin-anggaran'],
        'pegawai.delete' => [],
        'pejabat.view' => ['admin-anggaran', 'bud', 'pa-kpa'],
        'pejabat.edit' => ['admin-anggaran', 'pa-kpa'],
        'penomoran.view' => ['bud'],
        'penomoran.edit' => ['bud'],
        'user.view' => ['admin-anggaran'],
        'user.create' => [],
        'user.edit' => [],
        'user.delete' => [],
        'role.view' => [],
        'role.create' => [],
        'role.edit' => [],
        'role.delete' => [],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(self::MATRIKS) as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach (array_keys(self::ROLES) as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            $permissions = array_keys(array_filter(
                self::MATRIKS,
                fn (array $roles) => in_array($roleName, $roles, true)
            ));
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->buatAdmin();
    }

    private function buatAdmin(): void
    {
        $admin = User::where('username', 'admin')->first();

        if ($admin === null) {
            $password = env('SEED_ADMIN_PASSWORD') ?: Str::password(16, symbols: false);
            $admin = User::create(['username' => 'admin', 'password' => $password, 'active' => true]);

            $this->command?->info('Akun super-admin dibuat.');
            $this->command?->table(['Username', 'Password'], [['admin', env('SEED_ADMIN_PASSWORD') ? '(dari SEED_ADMIN_PASSWORD)' : $password]]);
            $this->command?->warn('Simpan password ini sekarang; tidak akan ditampilkan lagi.');
        }

        $admin->syncRoles([self::SUPER_ADMIN]);
    }
}
