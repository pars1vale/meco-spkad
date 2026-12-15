<?php

namespace Tests\Feature\Penganggaran;

use App\Models\Penganggaran\SubKegBl;
use App\Models\Penjadwalan\Tahap;
use App\Models\User;
use Database\Seeders\ReferensiSistemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Langkah 8a: Renja / sub kegiatan (gerbang jadwal, pagu TAPD, sumber dana, indikator, ajukan, salin). */
class RenjaTest extends TestCase
{
    use RefreshDatabase;

    private const TAHUN = 2026;

    private int $unitA;

    private int $unitB;

    private int $jadwal;

    private array $sub = [];

    private array $dana = [];

    private User $operator;

    private User $pa;

    private User $tapd;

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

    private function buatJadwal(string $nama, string $tahap, string $status, ?int $sumber = null, bool $subKeg = true): int
    {
        return DB::table('jadwal')->insertGetId([
            'id_tahap' => Tahap::where('kode', $tahap)->value('id'), 'tahun_anggaran' => self::TAHUN, 'nama_jadwal' => $nama,
            'waktu_mulai' => now()->subDay(), 'waktu_selesai' => now()->addMonth(), 'status' => $status,
            'allow_sub_kegiatan' => $subKeg, 'id_jadwal_sumber' => $sumber,
        ]);
    }

    private function userUnit(string $role, int $unit): User
    {
        $profil = DB::table('pegawai_profil')->insertGetId(['nama' => fake()->name()]);
        DB::table('pegawai')->insert(['id_pegawai_profil' => $profil, 'id_unit' => $unit, 'tahun_anggaran' => self::TAHUN, 'status' => 'aktif']);
        $user = User::factory()->create(['id_pegawai_profil' => $profil]);
        $user->assignRole($role);

        return $user;
    }

    private function kirim(string $method, string $uri, array $data = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->json($method, $uri, $data);
    }

    private function buat(string $sub = '0001', array $data = []): int
    {
        return $this->kirim('POST', '/penganggaran/renja', $data + [
            'id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub[$sub], 'waktu_pelaksanaan_start' => 1, 'waktu_pelaksanaan_finish' => 12,
            'lokasi' => [], 'label' => [],
        ])->assertCreated()->json('id');
    }

    /** Lengkapi syarat ajukan: pagu (TAPD), indikator, sumber dana = pagu. */
    private function lengkapi(int $id, string $pagu = '100000000'): void
    {
        $this->kirim('PUT', "/penganggaran/renja/$id/pagu", ['pagu_indikatif' => $pagu], $this->tapd)->assertOk();
        $this->kirim('PUT', "/penganggaran/renja/$id/indikator", ['baris' => [['jenis' => 'keluaran_subkegiatan', 'uraian' => 'Jumlah sekolah', 'target' => '10']]])->assertOk();
        $this->kirim('PUT', "/penganggaran/renja/$id/sumber-dana", ['baris' => [['id_sumber_dana' => $this->dana['DAU'], 'nominal' => $pagu]]])->assertOk();
    }

    public function test_halaman_tampil(): void
    {
        $id = $this->buat();
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/penganggaran/renja')->assertOk()->assertSee('Renja / Sub Kegiatan');
        $this->actingAs($this->tapd)->withSession(['tahun_anggaran' => self::TAHUN])->get("/penganggaran/renja/$id/detail")->assertOk()->assertSee('Pagu Indikatif (TAPD)');
        $this->kirim('GET', '/penganggaran/renja/data?draw=1&filter[jadwal]='.$this->jadwal)->assertOk()
            ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.status_teks', 'Draft')->assertJsonPath('data.0._aksi.detail', route('penganggaran.renja.detail', $id));
    }

    public function test_tambah_mengikuti_jadwal_aktif_dan_aturan_nomenklatur(): void
    {
        $id = $this->buat('0001', ['lokasi' => [DB::table('wilayah')->insertGetId(['jenis' => 'distrik', 'kode_wilayah' => '95.01', 'nama_wilayah' => 'Dekai'])]]);
        $m = SubKegBl::find($id);
        $this->assertSame([$this->jadwal, self::TAHUN, 'draft', $this->operator->id], [$m->id_jadwal, $m->tahun_anggaran, $m->status, $m->created_by]);
        $this->assertSame(1, $m->lokasi()->count());

        $this->kirim('POST', '/penganggaran/renja', ['id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0001'], 'lokasi' => [], 'label' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Sub kegiatan 1.01.02.2.01.0001 sudah ada untuk Dinas Pendidikan pada jadwal ini.');
        $this->kirim('POST', '/penganggaran/renja', ['id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0003'], 'lokasi' => [], 'label' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Sub kegiatan tidak berlaku atau tidak aktif pada TA 2026.');
        $this->kirim('POST', '/penganggaran/renja', ['id_unit' => $this->unitB, 'id_sub_kegiatan' => $this->sub['0002'], 'lokasi' => [], 'label' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        $this->kirim('POST', '/penganggaran/renja', ['id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0002'], 'waktu_pelaksanaan_start' => 6, 'waktu_pelaksanaan_finish' => 3, 'lokasi' => [], 'label' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Bulan selesai pelaksanaan tidak boleh sebelum bulan mulai.');

        // ubah: unit & sub kegiatan terkunci
        $this->kirim('PUT', "/penganggaran/renja/$id", ['id_unit' => $this->unitB, 'id_sub_kegiatan' => $this->sub['0002'], 'pagu_tahun_depan' => 5000, 'lokasi' => [], 'label' => []])->assertOk();
        $this->assertSame([$this->unitA, $this->sub['0001'], '5000.00', 0], [$m->fresh()->id_unit, $m->fresh()->id_sub_kegiatan, $m->fresh()->pagu_tahun_depan, $m->lokasi()->count()]);

        // hapus (soft delete) lalu tambah lagi: baris lama dipulihkan, bukan bentrok UNIQUE
        $this->kirim('DELETE', "/penganggaran/renja/$id")->assertOk();
        $this->assertSame($id, $this->buat('0001'));
        $this->assertSame(1, SubKegBl::count());
    }

    public function test_gerbang_jadwal(): void
    {
        $id = $this->buat();
        DB::table('jadwal')->where('id', $this->jadwal)->update(['waktu_selesai' => now()->subHour()]);

        $this->kirim('PUT', "/penganggaran/renja/$id", ['lokasi' => [], 'label' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Input pada jadwal "Renja 2026" tidak sedang dibuka untuk unit ini (jadwal tidak aktif, di luar waktu, atau tahap ini tidak diizinkan).');

        // perpanjangan unit membuka kembali gerbang
        DB::table('jadwal_unit')->insert(['id_jadwal' => $this->jadwal, 'id_unit' => $this->unitA, 'waktu_selesai_override' => now()->addDay(), 'alasan' => 'x']);
        $this->kirim('PUT', "/penganggaran/renja/$id", ['lokasi' => [], 'label' => []])->assertOk();

        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'ditutup']);
        $this->kirim('POST', '/penganggaran/renja', ['id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0002'], 'lokasi' => [], 'label' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Belum ada jadwal aktif pada TA 2026.');
    }

    public function test_pagu_sumber_dana_indikator_dan_ajukan(): void
    {
        $id = $this->buat();

        $this->kirim('PUT', "/penganggaran/renja/$id/pagu", ['pagu_indikatif' => 1000])->assertForbidden();
        $this->kirim('POST', "/penganggaran/renja/$id/ajukan", user: $this->pa)
            ->assertUnprocessable()->assertJsonPath('message', 'Belum dapat diajukan: pagu indikatif belum diisi TAPD; indikator belum diisi; sumber dana belum diisi.');

        $this->lengkapi($id, '100000000');
        $this->kirim('PUT', "/penganggaran/renja/$id/sumber-dana", ['baris' => [
            ['id_sumber_dana' => $this->dana['DAU'], 'nominal' => 60000000], ['id_sumber_dana' => $this->dana['DAU'], 'nominal' => 1],
        ]])->assertUnprocessable()->assertJsonPath('message', 'Sumber dana yang sama tidak boleh dipilih dua kali.');

        // id baris sumber dana yang sudah ada dipertahankan (dirujuk rincian & DPA)
        $idDau = DB::table('sub_keg_bl_sumberdana')->where('id_sumber_dana', $this->dana['DAU'])->value('id');
        $this->kirim('PUT', "/penganggaran/renja/$id/sumber-dana", ['baris' => [
            ['id_sumber_dana' => $this->dana['DAU'], 'nominal' => 60000000], ['id_sumber_dana' => $this->dana['DAK'], 'nominal' => 30000000],
        ]])->assertOk();
        $this->assertSame($idDau, DB::table('sub_keg_bl_sumberdana')->where('id_sumber_dana', $this->dana['DAU'])->value('id'));

        $this->kirim('POST', "/penganggaran/renja/$id/ajukan", user: $this->operator)->assertForbidden();
        $this->kirim('POST', "/penganggaran/renja/$id/ajukan", user: $this->pa)
            ->assertUnprocessable()->assertJsonPath('message', 'Belum dapat diajukan: total sumber dana (Rp 90.000.000,00) harus sama dengan pagu (Rp 100.000.000,00).');

        $this->kirim('PUT', "/penganggaran/renja/$id/sumber-dana", ['baris' => [
            ['id_sumber_dana' => $this->dana['DAU'], 'nominal' => 70000000], ['id_sumber_dana' => $this->dana['DAK'], 'nominal' => 30000000],
        ]])->assertOk();
        $this->kirim('POST', "/penganggaran/renja/$id/ajukan", user: $this->pa)->assertOk();

        $m = SubKegBl::find($id);
        $this->assertSame('diajukan', $m->status);
        $this->assertSame(1, $m->approvalLogs()->count());

        // setelah diajukan: terkunci
        $this->kirim('PUT', "/penganggaran/renja/$id", ['lokasi' => [], 'label' => []])
            ->assertUnprocessable()->assertJsonPath('message', 'Dokumen berstatus "diajukan" tidak dapat diubah.');
        $this->kirim('PUT', "/penganggaran/renja/$id/pagu", ['pagu_indikatif' => 1], $this->tapd)->assertUnprocessable();
        $this->kirim('DELETE', "/penganggaran/renja/$id")->assertUnprocessable();
        $this->kirim('GET', '/penganggaran/renja/data?draw=1')->assertJsonPath('data.0._boleh.edit', false)->assertJsonPath('data.0.total_sumber_dana', '100000000.00');
    }

    public function test_cakupan_unit(): void
    {
        $id = $this->buat();
        $lain = $this->userUnit('operator-skpd', $this->unitB);

        $this->kirim('GET', '/penganggaran/renja/data?draw=1', user: $lain)->assertJsonPath('recordsTotal', 0);
        $this->kirim('GET', "/penganggaran/renja/$id/detail", user: $lain)->assertNotFound();
        $this->kirim('PUT', "/penganggaran/renja/$id/indikator", ['baris' => []], $lain)->assertNotFound();
        $this->kirim('GET', '/penganggaran/renja/data?draw=1', user: $this->tapd)->assertJsonPath('recordsTotal', 1);
    }

    public function test_salin_dari_jadwal_sumber(): void
    {
        $asal = $this->buat('0001');
        $this->lengkapi($asal, '50000000');
        $this->buat('0002');
        DB::table('sub_keg_bl')->insert(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitB, 'id_sub_kegiatan' => $this->sub['0001']]);

        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'dikunci']);
        $murni = $this->buatJadwal('Murni 2026', 'MURNI', 'aktif', $this->jadwal, subKeg: false);
        DB::table('jadwal')->where('id', $murni)->update(['allow_rincian_belanja' => true]);
        // sudah ada di jadwal tujuan: dilewati
        DB::table('sub_keg_bl')->insert(['id_jadwal' => $murni, 'tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0002']]);

        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/penganggaran/renja')->assertSee('Salin dari jadwal sumber');
        $this->kirim('POST', '/penganggaran/renja/salin')->assertOk()
            ->assertJsonPath('message', '1 sub kegiatan disalin, 1 dilewati (sudah ada, gerbang unit tertutup, atau nomenklatur tidak berlaku).');

        $baru = SubKegBl::where('id_jadwal', $murni)->where('id_sub_kegiatan', $this->sub['0001'])->firstOrFail();
        $this->assertSame([$asal, $this->unitA, 'draft', '50000000.00'], [$baru->id_sub_keg_bl_asal, $baru->id_unit, $baru->status, $baru->pagu_indikatif]);
        $this->assertSame([1, 1], [$baru->indikator()->count(), $baru->sumberdana()->count()]);
        $this->assertFalse(SubKegBl::where('id_jadwal', $murni)->where('id_unit', $this->unitB)->exists(), 'unit lain tidak ikut disalin');
    }
}
