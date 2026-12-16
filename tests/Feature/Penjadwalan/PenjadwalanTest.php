<?php

namespace Tests\Feature\Penjadwalan;

use App\Models\Penjadwalan\Jadwal;
use App\Models\Penjadwalan\Tahap;
use App\Models\User;
use App\Services\Penjadwalan\JadwalService;
use Database\Seeders\ReferensiSistemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Langkah 7c: tahap, sub tahap, periode RPJMD, jadwal (status, DPA aktif, gerbang input), perpanjangan unit, dokumen penetapan. */
class PenjadwalanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $tapd;

    private User $bud;

    private User $pimpinan;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, ReferensiSistemSeeder::class]);

        foreach (['admin' => 'admin-anggaran', 'tapd' => 'tapd', 'bud' => 'bud', 'pimpinan' => 'pimpinan'] as $p => $role) {
            $this->{$p} = User::factory()->create();
            $this->{$p}->assignRole($role);
        }
        $this->unit = DB::table('unit')->insertGetId(['tahun_anggaran' => 2026, 'kode_unit' => '1.01.0.00.0.00.01.0000', 'nama_unit' => 'Dinas Pendidikan']);
    }

    private function kirim(string $method, string $uri, array $data = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['tahun_anggaran' => 2026])->json($method, $uri, $data);
    }

    private function buatJadwal(string $kode = 'MURNI', string $nama = 'APBD Murni 2026'): int
    {
        return $this->kirim('POST', '/penjadwalan/jadwal', [
            'id_tahap' => Tahap::where('kode', $kode)->value('id'), 'nama_jadwal' => $nama,
            'waktu_mulai' => '2026-01-01T08:00', 'waktu_selesai' => '2026-01-31T16:00',
        ])->assertCreated()->json('id');
    }

    public function test_halaman_tampil(): void
    {
        foreach (['jadwal', 'jadwal-unit', 'dokumen-penetapan', 'tahap', 'sub-tahap', 'periode-rpjmd'] as $h) {
            $this->actingAs($this->admin)->withSession(['tahun_anggaran' => 2026])->get("/penjadwalan/$h")->assertOk();
            $this->kirim('GET', "/penjadwalan/$h/data?draw=1")->assertOk();
        }
    }

    public function test_jadwal_baru_mengikuti_bawaan_tahap(): void
    {
        $id = $this->buatJadwal('RENJA', 'Renja 2026');
        $j = Jadwal::find($id);

        $this->assertSame(['draft', 2026, true, false, false], [$j->status, $j->tahun_anggaran, $j->allow_sub_kegiatan, $j->allow_rincian_belanja, $j->allow_rak]);

        $this->kirim('POST', '/penjadwalan/jadwal', ['id_tahap' => $j->id_tahap, 'nama_jadwal' => 'X', 'waktu_mulai' => '2026-02-01T08:00', 'waktu_selesai' => '2026-01-01T08:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('waktu_selesai');

        $subMurni = DB::table('sub_tahap')->insertGetId(['id_tahap' => Tahap::where('kode', 'MURNI')->value('id'), 'nama_sub_tahap' => 'Rancangan']);
        $this->kirim('PUT', "/penjadwalan/jadwal/$id", ['id_tahap' => $j->id_tahap, 'id_sub_tahap' => $subMurni, 'nama_jadwal' => 'X',
            'waktu_mulai' => '2026-01-01T08:00', 'waktu_selesai' => '2026-01-31T16:00', 'allow_sub_kegiatan' => 1, 'allow_rincian_belanja' => 1, 'allow_rak' => 0])
            ->assertUnprocessable()->assertJsonPath('message', 'Sub tahap bukan bagian dari tahap Renja.');
    }

    public function test_alur_status_dan_satu_jadwal_aktif(): void
    {
        $a = $this->buatJadwal('MURNI', 'Murni');
        $b = $this->buatJadwal('PERGESERAN', 'Pergeseran I');

        $this->kirim('POST', "/penjadwalan/jadwal/$a/status/buka", [], $this->tapd)->assertOk();
        $this->kirim('POST', "/penjadwalan/jadwal/$b/status/buka", [], $this->tapd)
            ->assertUnprocessable()->assertJsonPath('message', 'Masih ada jadwal aktif TA 2026: "Murni". Tutup jadwal tersebut terlebih dahulu.');

        $this->kirim('POST', "/penjadwalan/jadwal/$a/status/kunci", [], $this->tapd)
            ->assertUnprocessable()->assertJsonPath('message', 'Kunci jadwal tidak dapat dilakukan: status jadwal "Aktif".');

        $this->kirim('POST', "/penjadwalan/jadwal/$a/status/tutup", [], $this->tapd)->assertOk();
        $this->kirim('POST', "/penjadwalan/jadwal/$a/status/buka-kembali", [], $this->tapd)->assertOk();
        $this->kirim('POST', "/penjadwalan/jadwal/$a/status/tutup", [], $this->tapd)->assertOk();
        $this->kirim('POST', "/penjadwalan/jadwal/$a/status/kunci", [], $this->tapd)->assertOk();
        $this->assertSame('dikunci', Jadwal::find($a)->status);

        // dikunci: tidak dapat diubah / dihapus
        $this->kirim('PUT', "/penjadwalan/jadwal/$a", ['id_tahap' => Jadwal::find($a)->id_tahap, 'nama_jadwal' => 'Y', 'waktu_mulai' => '2026-01-01T08:00',
            'waktu_selesai' => '2026-01-31T16:00', 'allow_sub_kegiatan' => 0, 'allow_rincian_belanja' => 0, 'allow_rak' => 0])
            ->assertUnprocessable()->assertJsonPath('message', 'Jadwal yang sudah dikunci tidak dapat diubah.');
        $this->kirim('DELETE', "/penjadwalan/jadwal/$a")->assertUnprocessable()->assertJsonPath('message', 'Hanya jadwal berstatus draft yang dapat dihapus.');

        // permission: pimpinan hanya melihat
        $this->kirim('POST', "/penjadwalan/jadwal/$b/status/buka", [], $this->pimpinan)->assertForbidden();
    }

    public function test_dpa_aktif_satu_per_tahun_dan_hanya_jadwal_dikunci(): void
    {
        $a = $this->buatJadwal('MURNI', 'Murni');
        $b = $this->buatJadwal('PERUBAHAN', 'Perubahan');

        $this->kirim('POST', "/penjadwalan/jadwal/$a/dpa-aktif", [], $this->bud)
            ->assertUnprocessable()->assertJsonPath('message', 'Hanya jadwal yang sudah dikunci (anggaran ditetapkan) yang dapat dijadikan DPA aktif.');
        $this->kirim('POST', "/penjadwalan/jadwal/$a/dpa-aktif", [], $this->tapd)->assertForbidden();

        Jadwal::whereIn('id', [$a, $b])->get()->each(fn ($j) => $j->forceFill(['status' => 'dikunci'])->save());

        // langkah 9: DPA jadwal wajib sudah dibentuk dan disahkan BUD
        $this->kirim('POST', "/penjadwalan/jadwal/$a/dpa-aktif", [], $this->bud)
            ->assertUnprocessable()->assertJsonPath('message', 'DPA jadwal ini belum dibentuk. Bentuk DPA di menu DPA → Daftar DPA.');
        foreach ([$a, $b] as $j) {
            DB::table('dpa')->insert(['id_jadwal' => $j, 'tahun_anggaran' => 2026, 'id_unit' => $this->unit, 'jenis' => 'pendapatan', 'status' => 'draft']);
        }
        $this->kirim('POST', "/penjadwalan/jadwal/$a/dpa-aktif", [], $this->bud)
            ->assertUnprocessable()->assertJsonPath('message', 'Masih ada 1 DPA pada jadwal ini yang belum disahkan BUD.');
        DB::table('dpa')->update(['status' => 'disahkan_bud']);

        $this->kirim('POST', "/penjadwalan/jadwal/$a/dpa-aktif", [], $this->bud)->assertOk();
        $this->kirim('POST', "/penjadwalan/jadwal/$b/dpa-aktif", [], $this->bud)->assertOk();

        $this->assertSame([$b], Jadwal::where('is_dpa_aktif', true)->pluck('id')->all());
        $this->assertSame($b, app(JadwalService::class)->jadwalDpaAktif(2026)->id);
    }

    public function test_hapus_jadwal_yang_sudah_dipakai_ditolak(): void
    {
        $a = $this->buatJadwal();
        DB::table('dokumen_penetapan')->insert(['id_jadwal' => $a, 'jenis' => 'perda_apbd', 'nomor' => '1', 'tanggal' => '2026-01-01']);

        $this->kirim('DELETE', "/penjadwalan/jadwal/$a")->assertUnprocessable()
            ->assertJsonPath('message', 'Jadwal tidak dapat dihapus karena sudah memiliki data dokumen penetapan.');

        $b = $this->buatJadwal('PERGESERAN', 'Kosong');
        $this->kirim('DELETE', "/penjadwalan/jadwal/$b")->assertOk();
        $this->assertSoftDeleted('jadwal', ['id' => $b]);
    }

    public function test_perpanjangan_unit_dan_gerbang_input(): void
    {
        $id = $this->buatJadwal(); // MURNI: semua allow menyala
        $service = app(JadwalService::class);

        $this->kirim('POST', '/penjadwalan/jadwal-unit', ['id_jadwal' => $id, 'id_unit' => $this->unit, 'waktu_selesai_override' => '2026-02-10T16:00', 'alasan' => 'x'], $this->tapd)
            ->assertUnprocessable()->assertJsonPath('message', 'Perpanjangan hanya untuk jadwal berstatus aktif atau ditutup.');

        $this->kirim('POST', "/penjadwalan/jadwal/$id/status/buka", [], $this->tapd)->assertOk();
        $jadwal = Jadwal::find($id);

        $this->assertTrue($service->bolehInput($jadwal, $this->unit, 'allow_rak', Carbon::parse('2026-01-15 10:00')));
        $this->assertFalse($service->bolehInput($jadwal, $this->unit, 'allow_rak', Carbon::parse('2026-02-05 10:00')), 'lewat batas');
        $this->assertFalse($service->bolehInput($jadwal, $this->unit, 'allow_rak', Carbon::parse('2025-12-31 10:00')), 'belum mulai');

        $this->kirim('POST', '/penjadwalan/jadwal-unit', ['id_jadwal' => $id, 'id_unit' => $this->unit, 'waktu_selesai_override' => '2026-01-20T16:00', 'alasan' => 'x'], $this->tapd)
            ->assertUnprocessable()->assertJsonPath('message', 'Batas waktu perpanjangan harus setelah batas akhir jadwal (31-01-2026 16:00).');
        $this->kirim('POST', '/penjadwalan/jadwal-unit', ['id_jadwal' => $id, 'id_unit' => $this->unit, 'waktu_selesai_override' => '2026-02-10T16:00'], $this->tapd)
            ->assertUnprocessable()->assertJsonValidationErrors('alasan');
        $this->kirim('POST', '/penjadwalan/jadwal-unit', ['id_jadwal' => $id, 'id_unit' => $this->unit, 'waktu_selesai_override' => '2026-02-10T16:00', 'alasan' => 'Banjir'], $this->pimpinan)
            ->assertForbidden(); // pimpinan tanpa jadwal.perpanjangan-unit

        $this->kirim('POST', '/penjadwalan/jadwal-unit', ['id_jadwal' => $id, 'id_unit' => $this->unit, 'waktu_selesai_override' => '2026-02-10T16:00', 'alasan' => 'Banjir'], $this->tapd)->assertCreated();
        $this->assertTrue($service->bolehInput($jadwal, $this->unit, 'allow_rak', Carbon::parse('2026-02-05 10:00')), 'diperpanjang');

        $jadwal->forceFill(['allow_rak' => false])->save();
        $this->assertFalse($service->bolehInput($jadwal, $this->unit, 'allow_rak', Carbon::parse('2026-01-15 10:00')), 'flag mati');

        $this->kirim('GET', '/penjadwalan/jadwal-unit/data?draw=1')->assertJsonPath('data.0.batas', '10-02-2026 16:00');
    }

    public function test_periode_rpjmd_lima_tahun_tidak_beririsan(): void
    {
        $this->kirim('POST', '/penjadwalan/periode-rpjmd', ['tahun_awal' => 2025])->assertCreated();
        $this->assertDatabaseHas('periode_rpjmd', ['tahun_awal' => 2025, 'tahun_akhir' => 2029]);

        $this->kirim('POST', '/penjadwalan/periode-rpjmd', ['tahun_awal' => 2027])
            ->assertUnprocessable()->assertJsonPath('message', 'Periode 2027–2031 beririsan dengan RPJMD 2025–2029.');
        $this->kirim('POST', '/penjadwalan/periode-rpjmd', ['tahun_awal' => 2030])->assertCreated();
    }

    public function test_dokumen_penetapan_unggah_ganti_unduh(): void
    {
        Storage::fake('local');
        $id = $this->buatJadwal();

        $this->kirim('POST', '/penjadwalan/dokumen-penetapan', ['id_jadwal' => $id, 'jenis' => 'perda_apbd', 'nomor' => '1 Tahun 2026', 'tanggal' => '2026-01-02'])
            ->assertUnprocessable()->assertJsonValidationErrors('berkas');
        $this->kirim('POST', '/penjadwalan/dokumen-penetapan', ['id_jadwal' => $id, 'jenis' => 'perda_apbd', 'nomor' => '1', 'tanggal' => '2026-01-02',
            'berkas' => UploadedFile::fake()->create('perda.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')])
            ->assertUnprocessable()->assertJsonValidationErrors('berkas');

        $dok = $this->kirim('POST', '/penjadwalan/dokumen-penetapan', ['id_jadwal' => $id, 'jenis' => 'perda_apbd', 'nomor' => '1 Tahun 2026', 'tanggal' => '2026-01-02',
            'berkas' => UploadedFile::fake()->create('perda.pdf', 100, 'application/pdf')])->assertCreated()->json('id');

        $lama = DB::table('dokumen_penetapan')->where('id', $dok)->value('file_path');
        Storage::disk('local')->assertExists($lama);
        $this->assertStringStartsWith('dokumen-penetapan/2026/', $lama);

        // ubah tanpa berkas: berkas tetap
        $this->kirim('PUT', "/penjadwalan/dokumen-penetapan/$dok", ['id_jadwal' => $id, 'jenis' => 'perda_apbd', 'nomor' => '1 Tahun 2026', 'tanggal' => '2026-01-03'])->assertOk();
        $this->assertSame($lama, DB::table('dokumen_penetapan')->where('id', $dok)->value('file_path'));

        // ganti berkas
        $this->kirim('PUT', "/penjadwalan/dokumen-penetapan/$dok", ['id_jadwal' => $id, 'jenis' => 'perda_apbd', 'nomor' => '1 Tahun 2026', 'tanggal' => '2026-01-03',
            'berkas' => UploadedFile::fake()->create('perda-revisi.pdf', 100, 'application/pdf')])->assertOk();
        $baru = DB::table('dokumen_penetapan')->where('id', $dok)->value('file_path');
        $this->assertNotSame($lama, $baru);
        Storage::disk('local')->assertExists($baru);

        $this->kirim('GET', '/penjadwalan/dokumen-penetapan/data?draw=1')->assertJsonPath('data.0._aksi.unduh', route('penjadwalan.dokumen-penetapan.unduh', $dok));
        $this->actingAs($this->bud)->withSession(['tahun_anggaran' => 2026])->get("/penjadwalan/dokumen-penetapan/$dok/unduh")
            ->assertOk()->assertDownload('Perda_APBD_1_Tahun_2026.pdf');

        // bud hanya boleh melihat
        $this->kirim('DELETE', "/penjadwalan/dokumen-penetapan/$dok", [], $this->bud)->assertForbidden();
    }
}
