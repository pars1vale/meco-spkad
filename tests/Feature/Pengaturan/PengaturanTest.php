<?php

namespace Tests\Feature\Pengaturan;

use App\Models\Kepegawaian\Pegawai;
use App\Models\Kepegawaian\PegawaiProfil;
use App\Models\Organisasi\Unit;
use App\Models\Referensi\Jabatan;
use App\Models\Sistem\Penomoran;
use App\Models\User;
use App\Services\Kepegawaian\PejabatService;
use Database\Seeders\ReferensiSistemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Langkah 7d: perangkat daerah, pegawai, pejabat, penomoran F17, manajemen user, role & permission. */
class PengaturanTest extends TestCase
{
    use RefreshDatabase;

    private const TAHUN = 2026;

    private User $super;

    private User $admin;

    private int $skpdA;

    private int $skpdB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, ReferensiSistemSeeder::class]);

        $this->super = User::where('username', 'admin')->firstOrFail();
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin-anggaran');

        $this->skpdA = $this->unit('1.01.0.00.0.00.01.0000', 'Dinas Pendidikan');
        $this->skpdB = $this->unit('5.02.0.00.0.00.01.0000', 'BKAD');
    }

    private function kirim(string $method, string $uri, array $data = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->super)->withSession(['tahun_anggaran' => self::TAHUN])->json($method, $uri, $data);
    }

    private function unit(string $kode, string $nama, ?int $induk = null, int $tahun = self::TAHUN): int
    {
        return DB::table('unit')->insertGetId(['tahun_anggaran' => $tahun, 'kode_unit' => $kode, 'nama_unit' => $nama, 'id_induk' => $induk]);
    }

    private function pegawai(int $unit, array $data = []): int
    {
        return $this->kirim('POST', '/pengaturan/pegawai', $data + [
            'nama' => fake()->name(), 'id_unit' => $unit, 'status' => 'aktif',
        ])->assertCreated()->json('id');
    }

    private function userSkpd(string $role, int $unit): User
    {
        $profil = Pegawai::find($this->pegawai($unit))->id_pegawai_profil;
        $user = User::factory()->create(['id_pegawai_profil' => $profil]);
        $user->assignRole($role);

        return $user;
    }

    private function jabatan(string $kode): int
    {
        return Jabatan::where('kode', $kode)->value('id');
    }

    public function test_halaman_tampil(): void
    {
        foreach (['perangkat-daerah', 'pegawai', 'pejabat', 'penomoran', 'user', 'role'] as $h) {
            $this->actingAs($this->super)->withSession(['tahun_anggaran' => self::TAHUN])->get("/pengaturan/$h")->assertOk();
            $this->kirim('GET', "/pengaturan/$h/data?draw=1")->assertOk();
        }

        $role = Role::findByName('operator-skpd')->id;
        $this->actingAs($this->super)->withSession(['tahun_anggaran' => self::TAHUN])->get("/pengaturan/role/$role/permission")
            ->assertOk()->assertSee('renja.view');
    }

    public function test_permission_menu_sesuai_matriks(): void
    {
        $this->kirim('GET', '/pengaturan/user/data?draw=1', user: $this->admin)->assertOk();
        $this->kirim('POST', '/pengaturan/user', ['username' => 'x'], $this->admin)->assertForbidden();
        $this->kirim('GET', '/pengaturan/role/data?draw=1', user: $this->admin)->assertForbidden();
        $this->kirim('GET', '/pengaturan/penomoran/data?draw=1', user: $this->admin)->assertForbidden();

        $bud = User::factory()->create();
        $bud->assignRole('bud');
        $this->kirim('GET', '/pengaturan/penomoran/data?draw=1', user: $bud)->assertOk();
        $this->kirim('GET', '/pengaturan/pegawai/data?draw=1', user: $bud)->assertForbidden();
    }

    public function test_perangkat_daerah_hierarki_dan_bidang_urusan(): void
    {
        $urusan = DB::table('urusan')->insertGetId(['kode_urusan' => '1', 'nama_urusan' => 'Wajib', 'berlaku_dari' => 2025]);
        $bidang = collect(['1.01', '1.02', '1.03', '1.04'])->map(fn ($k) => DB::table('bidang_urusan')
            ->insertGetId(['id_urusan' => $urusan, 'kode_bidang_urusan' => $k, 'nama_bidang_urusan' => "B $k", 'berlaku_dari' => 2025]));

        $skpd = $this->kirim('POST', '/pengaturan/perangkat-daerah', [
            'kode_unit' => '1.03.0.00.0.00.01.0000', 'nama_unit' => 'Dinas PU', 'active' => 1, 'bidang_urusan' => [$bidang[2], $bidang[0]],
        ])->assertCreated()->json('id');
        $this->assertSame([[$bidang[2], 1], [$bidang[0], 2]], DB::table('unit_bidang_urusan')->where('id_unit', $skpd)->orderBy('level')
            ->get()->map(fn ($r) => [$r->id_bidang_urusan, $r->level])->all());
        $this->kirim('GET', "/pengaturan/perangkat-daerah/$skpd")->assertJsonPath('data.bidang_urusan', [$bidang[2], $bidang[0]]);

        $this->kirim('POST', '/pengaturan/perangkat-daerah', ['kode_unit' => '1.03.0.00.0.00.01.0000', 'nama_unit' => 'X', 'active' => 1, 'bidang_urusan' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Kode unit 1.03.0.00.0.00.01.0000 sudah dipakai pada TA 2026.');
        $this->kirim('POST', '/pengaturan/perangkat-daerah', ['kode_unit' => '1.03.0.00.0.00.01.0001', 'nama_unit' => 'X', 'active' => 1, 'bidang_urusan' => $bidang->all()])
            ->assertUnprocessable()->assertJsonPath('message', 'Bidang urusan maksimal 3.');

        $sub = $this->kirim('POST', '/pengaturan/perangkat-daerah', [
            'id_induk' => $skpd, 'kode_unit' => '1.03.0.00.0.00.01.0001', 'nama_unit' => 'UPTD Alat Berat', 'active' => 1, 'bidang_urusan' => [],
        ])->assertCreated()->json('id');
        $this->kirim('POST', '/pengaturan/perangkat-daerah', ['id_induk' => $sub, 'kode_unit' => '1.03.0.00.0.00.01.0002', 'nama_unit' => 'X', 'active' => 1, 'bidang_urusan' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Induk harus SKPD; "UPTD Alat Berat" adalah sub unit.');
        $this->kirim('PUT', "/pengaturan/perangkat-daerah/$skpd", ['id_induk' => $this->skpdA, 'kode_unit' => '1.03.0.00.0.00.01.0000', 'nama_unit' => 'Dinas PU', 'active' => 1, 'bidang_urusan' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Unit ini masih memiliki sub unit sehingga tidak dapat dijadikan sub unit.');
        $this->kirim('DELETE', "/pengaturan/perangkat-daerah/$skpd")
            ->assertUnprocessable()->assertJsonPath('message', '"Dinas PU" masih memiliki sub unit; hapus atau pindahkan sub unitnya terlebih dahulu.');

        $this->kirim('GET', '/pengaturan/perangkat-daerah/data?draw=1&filter[jenis]=sub')->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.induk_teks', 'Dinas PU');

        // unit TA lain tidak terlihat
        $lain = $this->unit('9.99', 'Unit 2025', tahun: 2025);
        $this->kirim('GET', "/pengaturan/perangkat-daerah/$lain")->assertNotFound();

        // pilihan unit: cukup login, dibatasi cakupan unit
        $operator = $this->userSkpd('operator-skpd', $this->skpdA);
        $this->kirim('GET', '/pengaturan/perangkat-daerah/pilihan', user: $operator)->assertOk()
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $this->skpdA);

        $this->kirim('DELETE', "/pengaturan/perangkat-daerah/$sub")->assertOk();
        $this->kirim('DELETE', "/pengaturan/perangkat-daerah/$skpd")->assertOk();
        $this->assertSame(0, DB::table('unit_bidang_urusan')->count());
    }

    public function test_pegawai_profil_terenkripsi_dan_penempatan_per_tahun(): void
    {
        $nip = '198001012005011001';
        $id = $this->pegawai($this->skpdA, ['nama' => 'Budi', 'nip' => '19800101 200501 1 001', 'nik' => '3201010101010001', 'npwp' => '01.234.567.8-901.000']);
        $p = Pegawai::find($id)->pegawaiProfil;

        $this->assertSame([$nip, '3201010101010001', '012345678901000'], [$p->nip, $p->nik, $p->npwp]);
        $this->assertNotSame('3201010101010001', DB::table('pegawai_profil')->where('id', $p->id)->value('nik'), 'NIK tersimpan terenkripsi');
        $this->kirim('GET', '/pengaturan/pegawai/data?draw=1')->assertJsonPath('data.0.nik_samar', '3201••••••••0001');

        // NIP yang sudah ditempatkan di TA ini ditolak; di TA lain memakai profil yang sama
        $this->kirim('POST', '/pengaturan/pegawai', ['nama' => 'Budi', 'nip' => $nip, 'id_unit' => $this->skpdB, 'status' => 'aktif'])
            ->assertUnprocessable()->assertJsonPath('message', "Pegawai dengan NIP $nip sudah ditempatkan pada TA 2026 di Dinas Pendidikan; ubah data penempatan tersebut.");
        $unit2027 = $this->unit('1.01.0.00.0.00.01.0000', 'Dinas Pendidikan', tahun: 2027);
        $this->actingAs($this->super)->withSession(['tahun_anggaran' => 2027])
            ->postJson('/pengaturan/pegawai', ['nama' => 'Budi S.', 'nip' => $nip, 'id_unit' => $unit2027, 'status' => 'aktif'])->assertCreated();
        $this->assertSame(1, PegawaiProfil::count());
        $this->assertSame('Budi S.', $p->fresh()->nama);

        $this->kirim('POST', '/pengaturan/pegawai', ['nama' => 'X', 'nik' => '123', 'id_unit' => $this->skpdA, 'status' => 'aktif'])
            ->assertUnprocessable()->assertJsonValidationErrors('nik');

        // atasan berantai tidak boleh kembali ke dirinya
        $atasan = $this->pegawai($this->skpdA, ['nama' => 'Atasan']);
        $this->kirim('PUT', "/pengaturan/pegawai/$id", ['nama' => 'Budi', 'id_unit' => $this->skpdA, 'id_atasan' => $atasan, 'status' => 'aktif'])->assertOk();
        $this->kirim('PUT', "/pengaturan/pegawai/$atasan", ['nama' => 'Atasan', 'id_unit' => $this->skpdA, 'id_atasan' => $id, 'status' => 'aktif'])
            ->assertUnprocessable()->assertJsonPath('message', 'Atasan tidak valid: pegawai tidak dapat menjadi atasan dirinya sendiri (langsung maupun berantai).');
        $this->kirim('DELETE', "/pengaturan/pegawai/$atasan")->assertUnprocessable()->assertJsonPath('message', '"Atasan" masih menjadi atasan pegawai lain.');

        // PA/KPA: hanya pegawai unitnya, NIK disamarkan, tidak boleh mengubah
        $pa = $this->userSkpd('pa-kpa', $this->skpdB);
        $this->kirim('GET', '/pengaturan/pegawai/data?draw=1', user: $pa)->assertJsonPath('recordsTotal', 1);
        $this->kirim('GET', "/pengaturan/pegawai/$id", user: $pa)->assertNotFound();
        $milikB = Pegawai::where('id_unit', $this->skpdB)->value('id');
        DB::table('pegawai_profil')->where('id', Pegawai::find($milikB)->id_pegawai_profil)->update(['nik' => encrypt('3201999999990002', false)]);
        $this->kirim('GET', "/pengaturan/pegawai/$milikB", user: $pa)->assertOk()->assertJsonPath('data.nik', '3201••••••••0002');
        $this->kirim('PUT', "/pengaturan/pegawai/$milikB", ['nama' => 'X', 'id_unit' => $this->skpdB, 'status' => 'aktif'], $pa)->assertForbidden();

        // hapus (super-admin): profil tanpa penempatan lain & tanpa akun ikut terhapus
        $sendiri = $this->pegawai($this->skpdA, ['nama' => 'Sendiri']);
        $this->kirim('DELETE', "/pengaturan/pegawai/$sendiri")->assertOk();
        $this->assertFalse(PegawaiProfil::where('nama', 'Sendiri')->exists());
    }

    public function test_pejabat_aturan_jabatan_dan_penandatangan(): void
    {
        $sub = $this->unit('1.01.0.00.0.00.01.0001', 'UPTD', $this->skpdA);
        $kepala = $this->pegawai($this->skpdA, ['nama' => 'Kepala Dinas']);
        $kepala2 = $this->pegawai($this->skpdA, ['nama' => 'Kepala Baru']);
        $staf = $this->pegawai($sub, ['nama' => 'Staf UPTD']);
        $orangBkad = $this->pegawai($this->skpdB, ['nama' => 'Orang BKAD']);
        $pejabat = fn (array $d) => $d + ['berlaku_mulai' => '2026-01-01', 'status' => 'aktif'];

        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $sub, 'id_jabatan' => $this->jabatan('PA'), 'id_pegawai' => $staf]))
            ->assertUnprocessable()->assertJsonPath('message', 'Pengguna Anggaran hanya ditetapkan pada SKPD, bukan sub unit; gunakan KPA untuk sub unit.');
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('PA'), 'id_pegawai' => $orangBkad]))
            ->assertUnprocessable()->assertJsonPath('message', 'Orang BKAD ditempatkan di BKAD, bukan di SKPD unit ini.');

        $pa = $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('PA'), 'id_pegawai' => $kepala]))
            ->assertCreated()->json('id');
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('PA'), 'id_pegawai' => $kepala2, 'berlaku_mulai' => '2026-07-01']))
            ->assertUnprocessable()->assertJsonPath('message', 'Pengguna Anggaran di Dinas Pendidikan sudah dijabat Kepala Dinas (01-01-2026 s.d. sekarang). Isi tanggal selesai atau nonaktifkan pejabat tersebut terlebih dahulu.');

        // pergantian pejabat di tengah tahun
        $this->kirim('PUT', "/pengaturan/pejabat/$pa", $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('PA'), 'id_pegawai' => $kepala, 'berlaku_selesai' => '2026-06-30']))->assertOk();
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('PA'), 'id_pegawai' => $kepala2, 'berlaku_mulai' => '2026-07-01']))->assertCreated();

        // KPA di sub unit boleh dijabat pegawai SKPD yang sama; PPTK boleh lebih dari satu
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $sub, 'id_jabatan' => $this->jabatan('KPA'), 'id_pegawai' => $staf]))->assertCreated();
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('PPTK'), 'id_pegawai' => $staf]))->assertCreated();
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('PPTK'), 'id_pegawai' => $kepala2]))->assertCreated();

        // BUD tunggal se-pemda
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdB, 'id_jabatan' => $this->jabatan('BUD'), 'id_pegawai' => $orangBkad]))->assertCreated();
        $bkad2 = $this->pegawai($this->skpdA, ['nama' => 'Lain']);
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('BUD'), 'id_pegawai' => $bkad2]))
            ->assertUnprocessable()->assertJsonPath('message', 'Bendahara Umum Daerah pemda sudah dijabat Orang BKAD (01-01-2026 s.d. sekarang). Isi tanggal selesai atau nonaktifkan pejabat tersebut terlebih dahulu.');

        $s = app(PejabatService::class);
        $this->assertSame('Kepala Dinas', $s->penandatangan('PA', $this->skpdA, self::TAHUN, Carbon::parse('2026-03-01'))->pegawai->pegawaiProfil->nama);
        $this->assertSame('Kepala Baru', $s->penandatangan('PA', $this->skpdA, self::TAHUN, Carbon::parse('2026-08-01'))->pegawai->pegawaiProfil->nama);
        $this->assertSame('Orang BKAD', $s->penandatangan('BUD', $this->skpdA, self::TAHUN, Carbon::parse('2026-08-01'))->pegawai->pegawaiProfil->nama);
        $this->assertNull($s->penandatangan('PPK_SKPD', $this->skpdA, self::TAHUN));

        // PA/KPA: menetapkan pejabat unitnya sendiri, kecuali jabatan tingkat pemda
        $userPa = User::factory()->create(['id_pegawai_profil' => Pegawai::find($kepala2)->id_pegawai_profil]);
        $userPa->assignRole('pa-kpa');
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('PPK_SKPD'), 'id_pegawai' => $kepala]), $userPa)->assertCreated();
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdA, 'id_jabatan' => $this->jabatan('KUASA_BUD'), 'id_pegawai' => $kepala]), $userPa)
            ->assertUnprocessable()->assertJsonPath('message', 'Kuasa Bendahara Umum Daerah ditetapkan oleh BKAD, bukan oleh perangkat daerah.');
        $this->kirim('POST', '/pengaturan/pejabat', $pejabat(['id_unit' => $this->skpdB, 'id_jabatan' => $this->jabatan('PPTK'), 'id_pegawai' => $orangBkad]), $userPa)
            ->assertUnprocessable()->assertJsonPath('message', 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        $this->kirim('DELETE', "/pengaturan/pejabat/$pa", user: $userPa)
            ->assertUnprocessable()->assertJsonPath('message', 'Pengguna Anggaran ditetapkan oleh BKAD, bukan oleh perangkat daerah.');
        $this->kirim('GET', '/pengaturan/pejabat/data?draw=1', user: $userPa)->assertJsonPath('recordsTotal', 6);
    }

    public function test_penomoran_template_f17(): void
    {
        $bud = User::factory()->create();
        $bud->assignRole('bud');
        $data = ['jenis_dokumen' => 'spm', 'format_nomor' => '{URUT}/SPM/{KODE_UNIT}/{TAHUN}', 'panjang_urut' => 4, 'cakupan' => 'unit', 'reset_periode' => 'tahunan', 'diberikan_saat' => 'otorisasi'];

        $this->kirim('POST', '/pengaturan/penomoran', ['format_nomor' => 'SPM/{TAHUN}/{X}'] + $data, $bud)
            ->assertUnprocessable()->assertJsonValidationErrors('format_nomor');
        $this->kirim('POST', '/pengaturan/penomoran', ['format_nomor' => '{URUT}/SPM/{TAHUN}'] + $data, $bud)
            ->assertUnprocessable()->assertJsonPath('message', 'Penomoran per unit wajib memuat {KODE_UNIT} agar nomor antar-unit tidak kembar.');
        $this->kirim('POST', '/pengaturan/penomoran', ['reset_periode' => 'bulanan'] + $data, $bud)
            ->assertUnprocessable()->assertJsonPath('message', 'Penomoran dengan reset bulanan wajib memuat {BULAN} atau {BULAN_ROMAWI} agar nomor antar-bulan tidak kembar.');

        $id = $this->kirim('POST', '/pengaturan/penomoran', $data, $bud)->assertCreated()->json('id');
        $this->kirim('POST', '/pengaturan/penomoran', $data, $bud)
            ->assertUnprocessable()->assertJsonPath('message', 'Format penomoran SPM TA 2026 sudah ada; ubah data yang ada.');
        $this->kirim('GET', '/pengaturan/penomoran/data?draw=1', user: $bud)->assertJsonPath('data.0.contoh', '0001/SPM/[KODE-UNIT]/2026');

        // nomor sudah terbit: counter unit dibuat oleh PenomoranService
        Penomoran::query()->create(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => 'spm', 'cakupan' => 'unit', 'id_unit' => $this->skpdA,
            'format_nomor' => $data['format_nomor'], 'reset_periode' => 'tahunan', 'diberikan_saat' => 'otorisasi'])->forceFill(['nomor_terakhir' => 7])->save();

        $this->kirim('GET', '/pengaturan/penomoran/data?draw=1', user: $bud)->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.jumlah_terbit', 7)->assertJsonPath('data.0._boleh.delete', false);
        $this->kirim('PUT', "/pengaturan/penomoran/$id", ['cakupan' => 'global'] + $data, $bud)
            ->assertUnprocessable()->assertJsonPath('message', 'Nomor SPM sudah terbit pada TA ini: cakupan dan reset periode tidak dapat diubah lagi.');
        $this->kirim('PUT', "/pengaturan/penomoran/$id", ['format_nomor' => 'SPM-{URUT}/{KODE_UNIT}/{TAHUN}', 'jenis_dokumen' => 'spp'] + $data, $bud)->assertOk();
        $this->assertSame(['spm', 'SPM-{URUT}/{KODE_UNIT}/{TAHUN}'], [Penomoran::find($id)->jenis_dokumen, Penomoran::find($id)->format_nomor]);
        $this->kirim('DELETE', "/pengaturan/penomoran/$id", user: $bud)
            ->assertUnprocessable()->assertJsonPath('message', 'Format penomoran SPM tidak dapat dihapus karena sudah ada nomor yang terbit.');
    }

    public function test_manajemen_user(): void
    {
        $profil = Pegawai::find($this->pegawai($this->skpdA, ['nama' => 'Siti', 'nip' => '199001012015012002']))->id_pegawai_profil;
        $akun = ['username' => 'siti', 'password' => 'rahasia123', 'roles' => ['operator-skpd'], 'active' => 1];

        $this->kirim('POST', '/pengaturan/user', ['password' => null] + $akun)
            ->assertUnprocessable()->assertJsonPath('message', 'Password wajib diisi untuk akun baru.');
        $this->kirim('POST', '/pengaturan/user', $akun)
            ->assertUnprocessable()->assertJsonPath('message', 'Role Operator SKPD membutuhkan tautan ke pegawai: cakupan unit dibaca dari penempatan pegawai.');

        $id = $this->kirim('POST', '/pengaturan/user', ['id_pegawai_profil' => $profil] + $akun)->assertCreated()->json('id');
        $user = User::find($id);
        $this->assertTrue($user->hasRole('operator-skpd'));
        $this->kirim('GET', '/pengaturan/user/data?draw=1&filter[role]=operator-skpd')
            ->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.unit_teks', 'Dinas Pendidikan');

        $this->kirim('POST', '/pengaturan/user', ['username' => 'siti2', 'id_pegawai_profil' => $profil] + $akun)
            ->assertUnprocessable()->assertJsonPath('message', 'Pegawai ini sudah memiliki akun "siti".');
        $this->kirim('GET', '/pengaturan/user/opsi-pegawai')->assertJsonCount(0, 'results');

        // ubah tanpa password: password lama tetap; role pemda tidak butuh pegawai
        $hash = $user->password;
        $this->kirim('PUT', "/pengaturan/user/$id", ['password' => '', 'roles' => ['pimpinan'], 'id_pegawai_profil' => null] + $akun)->assertOk();
        $this->assertSame($hash, $user->fresh()->password);

        // login dengan NIP; akun nonaktif ditolak & sesinya diputus
        $this->kirim('PUT', "/pengaturan/user/$id", ['id_pegawai_profil' => $profil] + $akun)->assertOk();
        auth()->logout();
        $this->post('/login', ['username' => '199001012015012002', 'password' => 'rahasia123'])->assertRedirect('/tahun-anggaran/pilih');
        $this->assertAuthenticatedAs($user);
        auth()->logout();

        $this->kirim('PUT', "/pengaturan/user/$id", ['active' => 0, 'id_pegawai_profil' => $profil] + $akun)->assertOk();
        auth()->logout();
        $this->post('/login', ['username' => 'siti', 'password' => 'rahasia123']);
        $this->assertGuest();
        $this->actingAs($user->fresh())->withSession(['tahun_anggaran' => self::TAHUN])->get('/home')->assertRedirect('/login');
        $this->assertGuest();

        // akun sendiri & super-admin terakhir
        $this->kirim('PUT', "/pengaturan/user/{$this->super->id}", ['username' => 'admin', 'roles' => ['super-admin'], 'active' => 0])
            ->assertUnprocessable()->assertJsonPath('message', 'Anda tidak dapat menonaktifkan akun sendiri.');
        $this->kirim('PUT', "/pengaturan/user/{$this->super->id}", ['username' => 'admin', 'roles' => ['admin-anggaran'], 'active' => 1])
            ->assertUnprocessable()->assertJsonPath('message', 'Anda tidak dapat mencabut role Super Admin dari akun sendiri.');
        $this->kirim('DELETE', "/pengaturan/user/{$this->super->id}")
            ->assertUnprocessable()->assertJsonPath('message', 'Anda tidak dapat menghapus akun sendiri.');

        $super2 = User::factory()->create();
        $super2->assignRole('super-admin');
        $this->kirim('DELETE', "/pengaturan/user/{$this->super->id}", user: $super2)->assertOk();
        $this->kirim('PUT', "/pengaturan/user/{$super2->id}", ['username' => $super2->username, 'roles' => ['super-admin'], 'active' => 1], $super2)->assertOk();
        $this->kirim('DELETE', "/pengaturan/user/$id", user: $super2)->assertOk();
    }

    public function test_role_dan_permission(): void
    {
        $id = $this->kirim('POST', '/pengaturan/role', ['name' => 'operator-bidang'])->assertCreated()->json('id');
        $this->kirim('POST', '/pengaturan/role', ['name' => 'Operator Bidang'])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->kirim('PUT', "/pengaturan/role/$id/permission", ['permissions' => ['renja.view', 'pegawai.view']])->assertOk();
        $this->assertEqualsCanonicalizing(['renja.view', 'pegawai.view'], Role::find($id)->permissions->pluck('name')->all());
        $this->kirim('PUT', "/pengaturan/role/$id/permission", ['permissions' => ['tidak.ada']])
            ->assertUnprocessable()->assertJsonPath('message', 'Ada permission yang tidak dikenal.');

        $user = User::factory()->create();
        $user->assignRole('operator-bidang');
        $this->assertTrue($user->fresh()->can('pegawai.view'));
        $this->kirim('DELETE', "/pengaturan/role/$id")
            ->assertUnprocessable()->assertJsonPath('message', 'Role "operator-bidang" masih dipakai oleh user; cabut role dari user terlebih dahulu.');

        $sistem = Role::findByName('pptk')->id;
        $this->kirim('PUT', "/pengaturan/role/$sistem", ['name' => 'pptk-baru'])
            ->assertUnprocessable()->assertJsonPath('message', 'Nama role sistem tidak dapat diubah.');
        $this->kirim('DELETE', "/pengaturan/role/$sistem")
            ->assertUnprocessable()->assertJsonPath('message', 'Role sistem "PPTK" tidak dapat dihapus.');

        $super = Role::findByName('super-admin')->id;
        $this->actingAs($this->super)->withSession(['tahun_anggaran' => self::TAHUN])->get("/pengaturan/role/$super/permission")->assertNotFound();
        $this->kirim('PUT', "/pengaturan/role/$super/permission", ['permissions' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Super Admin selalu memiliki semua akses; permission-nya tidak diatur.');

        $user->removeRole('operator-bidang');
        $this->kirim('DELETE', "/pengaturan/role/$id")->assertOk();
    }
}
