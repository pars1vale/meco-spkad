<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Akun demo satu per role untuk mencoba alur di lingkungan lokal. TIDAK dipanggil DatabaseSeeder; jalankan manual:
 *
 *   php artisan db:seed --class=DemoUserSeeder
 *
 * Username = kode role, password = username + "123" (mis. kuasa-bud / kuasa-bud123). Aman dijalankan ulang.
 *
 * Role pemda ditempatkan di BKAD, role SKPD di Dinas Pendidikan (unit demo). Tiap akun tertaut pegawai aktif TA demo
 * (approval_log mewajibkan pegawai pelaku). pa-kpa memakai pegawai PA yang sudah ada di unit demo. Pejabat ikut ditetapkan
 * bila jabatan itu belum terisi: BUD & PPKD (bud), Kuasa BUD (kuasa-bud), PPK-SKPD, Bendahara Pengeluaran, PPTK.
 */
class DemoUserSeeder extends Seeder
{
    private const TAHUN = 2026;

    private const UNIT_PEMDA = '5.02.0.00.0.00.27.0000'; // Badan Pengelolaan Keuangan dan Aset Daerah

    private const UNIT_SKPD = '1.01.5.02.0.00.01.0000';  // Dinas Pendidikan

    /** role => [tingkat, nama pegawai demo, jabatan pejabat yang ditetapkan] */
    private const AKUN = [
        'super-admin' => ['pemda', 'Demo Super Admin', []],
        'admin-anggaran' => ['pemda', 'Demo Admin Anggaran', []],
        'tapd' => ['pemda', 'Demo TAPD', []],
        'bud' => ['pemda', 'Demo PPKD / BUD', ['BUD', 'PPKD']],
        'kuasa-bud' => ['pemda', 'Demo Kuasa BUD', ['KUASA_BUD']],
        'penyusun-spd' => ['pemda', 'Demo Penyusun SPD', []],
        'pimpinan' => ['pemda', 'Demo Pimpinan', []],
        'pa-kpa' => ['skpd', null, []], // pegawai PA unit demo yang sudah ada
        'ppk-skpd' => ['skpd', 'Demo PPK-SKPD', ['PPK_SKPD']],
        'operator-skpd' => ['skpd', 'Demo Operator SKPD', []],
        'bendahara-pengeluaran' => ['skpd', 'Demo Bendahara Pengeluaran', ['BP_PENGELUARAN']],
        'pptk' => ['skpd', 'Demo PPTK', ['PPTK']],
        'bendahara-penerimaan' => ['skpd', 'Demo Bendahara Penerimaan', ['BP_PENERIMAAN']],
    ];

    public function run(): void
    {
        $unit = [
            'pemda' => DB::table('unit')->where('tahun_anggaran', self::TAHUN)->where('kode_unit', self::UNIT_PEMDA)->value('id'),
            'skpd' => DB::table('unit')->where('tahun_anggaran', self::TAHUN)->where('kode_unit', self::UNIT_SKPD)->value('id'),
        ];
        if (in_array(null, $unit, true)) {
            $this->command?->error('Unit demo (BKAD / Dinas Pendidikan) TA '.self::TAHUN.' tidak ditemukan.');

            return;
        }
        $jabatan = DB::table('jabatan')->pluck('id', 'kode');
        $baris = [];

        DB::transaction(function () use ($unit, $jabatan, &$baris) {
            foreach (self::AKUN as $role => [$tingkat, $nama, $pejabat]) {
                $idUnit = $unit[$tingkat];
                $user = User::query()->firstOrNew(['username' => $role]);

                $profil = $user->id_pegawai_profil ?? ($nama === null
                    ? $this->profilPa($idUnit, $jabatan['PA'])
                    : DB::table('pegawai_profil')->insertGetId(['nama' => $nama, 'created_at' => now(), 'updated_at' => now()]));

                $pegawai = DB::table('pegawai')->where('id_pegawai_profil', $profil)->where('tahun_anggaran', self::TAHUN)->value('id')
                    ?? DB::table('pegawai')->insertGetId(['id_pegawai_profil' => $profil, 'id_unit' => $idUnit, 'tahun_anggaran' => self::TAHUN,
                        'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);

                $user->forceFill(['id_pegawai_profil' => $profil, 'password' => $role.'123', 'active' => true])->save();
                $user->syncRoles([$role]);

                foreach ($pejabat as $kode) {
                    $this->tetapkanPejabat($kode, (int) $jabatan[$kode], $idUnit, $pegawai);
                }

                $baris[] = [$role, $role.'123', DB::table('pegawai_profil')->where('id', $profil)->value('nama'),
                    DB::table('unit')->where('id', $idUnit)->value('nama_unit'), implode(', ', $pejabat)];
            }
        });

        $this->command?->table(['Username', 'Password', 'Pegawai', 'Unit', 'Pejabat'], $baris);
    }

    private function profilPa(int $idUnit, int $idJabatanPa): int
    {
        return (int) (DB::table('unit_pejabat')->join('pegawai', 'pegawai.id', '=', 'unit_pejabat.id_pegawai')
            ->where('unit_pejabat.id_unit', $idUnit)->where('unit_pejabat.id_jabatan', $idJabatanPa)
            ->where('unit_pejabat.tahun_anggaran', self::TAHUN)->where('unit_pejabat.status', 'aktif')
            ->value('pegawai.id_pegawai_profil')
            ?? throw new \RuntimeException('Unit demo belum punya pejabat PA aktif.'));
    }

    /** Tetapkan bila jabatan itu belum terisi (PPKD/BUD: se-pemda; lainnya: per unit) — tidak menimpa pejabat yang ada. */
    private function tetapkanPejabat(string $kode, int $idJabatan, int $idUnit, int $idPegawai): void
    {
        $sudah = DB::table('unit_pejabat')->where('id_jabatan', $idJabatan)->where('tahun_anggaran', self::TAHUN)->where('status', 'aktif')
            ->when(! in_array($kode, ['PPKD', 'BUD'], true), fn ($q) => $q->where(fn ($q) => $q->where('id_unit', $idUnit)
                ->when($kode === 'KUASA_BUD' || $kode === 'PPTK', fn ($q) => $q->where('id_pegawai', $idPegawai))))
            ->exists();

        if (! $sudah) {
            DB::table('unit_pejabat')->insert(['id_unit' => $idUnit, 'id_pegawai' => $idPegawai, 'id_jabatan' => $idJabatan,
                'tahun_anggaran' => self::TAHUN, 'berlaku_mulai' => self::TAHUN.'-01-01', 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
