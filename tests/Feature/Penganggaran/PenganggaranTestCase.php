<?php

namespace Tests\Feature\Penganggaran;

use App\Models\Penjadwalan\Tahap;
use App\Models\User;
use Database\Seeders\ReferensiSistemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Fixture bersama tes penganggaran: 2 unit, nomenklatur, sumber dana, jadwal Renja aktif, user per role. */
abstract class PenganggaranTestCase extends TestCase
{
    use RefreshDatabase;

    protected const TAHUN = 2026;

    protected int $unitA;

    protected int $unitB;

    protected int $jadwal;

    protected array $sub = [];

    protected array $dana = [];

    protected User $operator;

    protected User $pa;

    protected User $tapd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, ReferensiSistemSeeder::class]);

        $this->unitA = DB::table('unit')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_unit' => '1.01.0.00.0.00.01.0000', 'nama_unit' => 'Dinas Pendidikan']);
        $this->unitB = DB::table('unit')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_unit' => '1.02.0.00.0.00.01.0000', 'nama_unit' => 'Dinas Kesehatan']);

        $urusan = DB::table('urusan')->insertGetId(['kode_urusan' => '1', 'nama_urusan' => 'Wajib', 'berlaku_dari' => 2025]);
        $bidang = DB::table('bidang_urusan')->insertGetId(['id_urusan' => $urusan, 'kode_bidang_urusan' => '1.01', 'nama_bidang_urusan' => 'Pendidikan', 'berlaku_dari' => 2025]);
        $program = DB::table('program')->insertGetId(['id_bidang_urusan' => $bidang, 'kode_program' => '1.01.02', 'nama_program' => 'Pengelolaan Pendidikan', 'berlaku_dari' => 2025]);
        $kegiatan = DB::table('kegiatan')->insertGetId(['id_program' => $program, 'kode_kegiatan' => '1.01.02.2.01', 'nama_kegiatan' => 'Pengelolaan SD', 'berlaku_dari' => 2025]);
        foreach (['0001' => [2025, null], '0002' => [2025, null], '0003' => [2020, 2025]] as $k => [$dari, $sampai]) {
            $this->sub[$k] = DB::table('sub_kegiatan')->insertGetId(['id_kegiatan' => $kegiatan, 'kode_sub_kegiatan' => $k, 'kode_lengkap' => "1.01.02.2.01.$k",
                'nama_sub_kegiatan' => "Sub $k", 'berlaku_dari' => $dari, 'berlaku_sampai' => $sampai]);
        }
        foreach (['DAU', 'DAK'] as $k) {
            $this->dana[$k] = DB::table('sumber_dana')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_dana' => $k, 'nama_dana' => $k]);
        }

        $this->jadwal = $this->buatJadwal('Renja 2026', 'RENJA', 'aktif');

        $this->operator = $this->userUnit('operator-skpd', $this->unitA);
        $this->pa = $this->userUnit('pa-kpa', $this->unitA);
        $this->tapd = User::factory()->create();
        $this->tapd->assignRole('tapd');
    }

    protected function buatJadwal(string $nama, string $tahap, string $status, ?int $sumber = null, bool $subKeg = true): int
    {
        return DB::table('jadwal')->insertGetId([
            'id_tahap' => Tahap::where('kode', $tahap)->value('id'), 'tahun_anggaran' => self::TAHUN, 'nama_jadwal' => $nama,
            'waktu_mulai' => now()->subDay(), 'waktu_selesai' => now()->addMonth(), 'status' => $status,
            'allow_sub_kegiatan' => $subKeg, 'id_jadwal_sumber' => $sumber,
        ]);
    }

    protected function userUnit(string $role, int $unit): User
    {
        $profil = DB::table('pegawai_profil')->insertGetId(['nama' => fake()->name()]);
        DB::table('pegawai')->insert(['id_pegawai_profil' => $profil, 'id_unit' => $unit, 'tahun_anggaran' => self::TAHUN, 'status' => 'aktif']);
        $user = User::factory()->create(['id_pegawai_profil' => $profil]);
        $user->assignRole($role);

        return $user;
    }

    protected function kirim(string $method, string $uri, array $data = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->json($method, $uri, $data);
    }

    protected function buat(string $sub = '0001', array $data = []): int
    {
        return $this->kirim('POST', '/penganggaran/renja', $data + [
            'id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub[$sub], 'waktu_pelaksanaan_start' => 1, 'waktu_pelaksanaan_finish' => 12,
            'lokasi' => [], 'label' => [],
        ])->assertCreated()->json('id');
    }

    /** Lengkapi syarat ajukan: pagu (TAPD), indikator, sumber dana = pagu. */
    protected function lengkapi(int $id, string $pagu = '100000000'): void
    {
        $this->kirim('PUT', "/penganggaran/renja/$id/pagu", ['pagu_indikatif' => $pagu], $this->tapd)->assertOk();
        $this->kirim('PUT', "/penganggaran/renja/$id/indikator", ['baris' => [['jenis' => 'keluaran_subkegiatan', 'uraian' => 'Jumlah sekolah', 'target' => '10']]])->assertOk();
        $this->kirim('PUT', "/penganggaran/renja/$id/sumber-dana", ['baris' => [['id_sumber_dana' => $this->dana['DAU'], 'nominal' => $pagu]]])->assertOk();
    }
}
