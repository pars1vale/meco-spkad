<?php

namespace Tests\Feature\Dpa;

use App\Models\Dpa\Dpa;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Penjadwalan\Tahap;
use App\Models\Referensi\Jabatan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Penganggaran\PenganggaranTestCase;

/** Langkah 9: pembentukan DPA dari anggaran dikunci, alur ajukan → verifikasi → sahkan → kunci, DPA aktif. */
class DpaTest extends PenganggaranTestCase
{
    private User $verifikator;

    private User $admin;

    private User $bud;

    private int $id;

    private int $pendapatan;

    private int $rincian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRka();
        DB::table('jadwal')->where('id', $this->jadwal)->update(['id_tahap' => Tahap::where('kode', 'MURNI')->value('id'), 'allow_rak' => true]);
        $this->verifikator = $this->userUnit('tapd', $this->unitB);
        $this->admin = $this->userUnit('admin-anggaran', $this->unitB);
        $this->bud = $this->userUnit('bud', $this->unitB);

        $this->id = $this->dokumen('1000000', ['DAU' => '999000']);
        $kel = $this->kelompok($this->id, 'subtitle', 'Rapat');
        $this->rincian = $this->kirim('POST', "/penganggaran/rka-belanja/{$this->id}/rincian", $this->dataRincian($this->id, $kel))->assertCreated()->json('id');
        $this->kirim('POST', "/penganggaran/rak/{$this->id}/bagi-rata")->assertOk();

        $akun = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '4.1.01.01.01.0001', 'nama_akun' => 'Pajak', 'level' => 6, 'jenis_akun' => 'pendapatan']);
        $this->pendapatan = $this->kirim('POST', '/penganggaran/rka-pendapatan', ['id_unit' => $this->unitA, 'id_akun' => $akun, 'uraian' => 'Pajak hotel', 'nilai' => 1500000])->assertCreated()->json('id');
    }

    /** Ajukan, validasi, tetapkan & kunci anggaran jadwal fixture. */
    private function kunciAnggaran(): void
    {
        $this->kirim('POST', "/penganggaran/renja/{$this->id}/ajukan", user: $this->pa)->assertOk();
        $this->kirim('POST', "/penganggaran/rka-pendapatan/{$this->pendapatan}/ajukan", user: $this->pa)->assertOk();
        foreach (['sub_keg_bl' => $this->id, 'rka_pendapatan' => $this->pendapatan] as $jenis => $id) {
            foreach (['verifikasi', 'validasi'] as $aksi) {
                $this->kirim('POST', "/penganggaran/verifikasi/$jenis/$id/$aksi", user: $this->verifikator)->assertOk();
            }
        }
        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'ditutup']);
        $this->kirim('POST', "/penganggaran/penetapan/{$this->jadwal}/tetapkan", user: $this->verifikator)->assertOk();
        DB::table('dokumen_penetapan')->insert(['id_jadwal' => $this->jadwal, 'jenis' => 'perda_apbd', 'nomor' => '1 Tahun 2026', 'tanggal' => '2026-12-20']);
        $this->kirim('POST', "/penganggaran/penetapan/{$this->jadwal}/kunci", user: $this->verifikator)->assertOk();
    }

    private function halaman(string $uri, User $user)
    {
        return $this->actingAs($user)->withSession(['tahun_anggaran' => self::TAHUN])->get($uri);
    }

    private function tetapkanPpkd(): void
    {
        $profil = DB::table('pegawai_profil')->insertGetId(['nama' => 'Kepala BKAD', 'nip' => '197001012000011001']);
        $pegawai = DB::table('pegawai')->insertGetId(['id_pegawai_profil' => $profil, 'id_unit' => $this->unitB, 'tahun_anggaran' => self::TAHUN, 'status' => 'aktif']);
        DB::table('unit_pejabat')->insert(['id_unit' => $this->unitB, 'id_pegawai' => $pegawai, 'id_jabatan' => Jabatan::where('kode', 'PPKD')->value('id'),
            'tahun_anggaran' => self::TAHUN, 'berlaku_mulai' => '2026-01-01', 'status' => 'aktif']);
    }

    public function test_bentuk_alur_dan_dpa_aktif(): void
    {
        $this->kunciAnggaran();
        $this->halaman('/dpa', $this->admin)->assertOk()->assertSee('Bentuk DPA: Renja 2026')->assertSee('DPA belum dibentuk');

        // pembentukan: 1 belanja + 1 pendapatan, snapshot rincian
        $this->kirim('POST', "/dpa/bentuk/{$this->jadwal}", user: $this->pa)->assertForbidden();
        $this->kirim('POST', "/dpa/bentuk/{$this->jadwal}", user: $this->admin)->assertOk()
            ->assertJsonPath('message', 'DPA dibentuk: 1 belanja, 1 pendapatan, 0 pembiayaan.');
        $this->kirim('POST', "/dpa/bentuk/{$this->jadwal}", user: $this->admin)->assertUnprocessable()
            ->assertJsonPath('message', 'Semua dokumen anggaran jadwal "Renja 2026" sudah memiliki DPA.');

        $belanja = Dpa::where('jenis', 'belanja')->sole();
        $pendapatan = Dpa::where('jenis', 'pendapatan')->sole();
        $this->assertSame(['draft', '999000.00', $this->unitA, 'DPA/A.1/1.01.0.00.0.00.01.0000/01/2026'],
            [$belanja->status, $belanja->total_anggaran, $belanja->id_unit, $belanja->nomor_dpa]);
        $r = $belanja->rincian()->sole();
        $this->assertSame([$this->rincian, $this->rincian, $this->idDana($this->id), 'Narasumber', '999000.00'],
            [$r->id_rincian_asal, $r->id_rincian_akar, $r->id_sumberdana_subkeg, $r->uraian, $r->total_harga]);
        $this->assertSame(['1500000.00', $this->pendapatan], [$pendapatan->total_anggaran, $pendapatan->rincian()->sole()->id_rka_pendapatan]);
        $this->halaman('/dpa', $this->admin)->assertSee('data-cek="cocok"', false)->assertDontSee('Bentuk DPA: Renja 2026');

        // ajukan (PA/KPA) & kembalikan (TAPD, alasan wajib)
        $this->kirim('POST', "/dpa/{$belanja->id}/ajukan", user: $this->operator)->assertForbidden();
        $this->kirim('POST', "/dpa/{$belanja->id}/ajukan", user: $this->pa)->assertOk();
        $this->kirim('POST', "/dpa/{$belanja->id}/kembalikan", user: $this->verifikator)->assertUnprocessable()->assertJsonPath('message', 'Alasan wajib diisi.');
        $this->kirim('POST', "/dpa/{$belanja->id}/kembalikan", ['alasan' => 'Periksa ulang'], $this->verifikator)->assertOk();
        $this->assertSame('draft', $belanja->fresh()->status);

        // aksi massal per jadwal
        $this->kirim('POST', "/dpa/massal/ajukan?jadwal={$this->jadwal}", user: $this->pa)->assertOk()
            ->assertJsonPath('message', '2 DPA diajukan ke TAPD, 0 dilewati.');
        $this->kirim('POST', "/dpa/massal/verifikasi?jadwal={$this->jadwal}", user: $this->verifikator)->assertOk();
        $this->kirim('POST', "/dpa/massal/sahkan?jadwal={$this->jadwal}", user: $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', 'Tidak ada DPA yang dapat diproses. PPKD belum ditetapkan untuk TA 2026. Tetapkan di menu Pengaturan → Pejabat Pengelola Keuangan.');

        // DPA aktif ditolak selama belum disahkan
        $this->kirim('POST', "/penjadwalan/jadwal/{$this->jadwal}/dpa-aktif", user: $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', 'Masih ada 2 DPA pada jadwal ini yang belum disahkan BUD.');

        $this->tetapkanPpkd();
        $this->kirim('POST', "/dpa/massal/sahkan?jadwal={$this->jadwal}", user: $this->bud)->assertOk()
            ->assertJsonPath('message', '2 DPA disahkan BUD, 0 dilewati.');
        $belanja->refresh();
        $this->assertSame(['disahkan_bud', 'Kepala BKAD', '197001012000011001', 'Pejabat Pengelola Keuangan Daerah'],
            [$belanja->status, $belanja->ttd_nama, $belanja->ttd_nip, $belanja->ttd_jabatan]);
        $this->assertSame(['ajukan', 'kembalikan', 'ajukan', 'verifikasi', 'sahkan'], $belanja->approvalLogs->pluck('langkah')->all());

        $this->kirim('POST', "/penjadwalan/jadwal/{$this->jadwal}/dpa-aktif", user: $this->bud)->assertOk();
        $this->assertTrue(Jadwal::find($this->jadwal)->is_dpa_aktif);
        $this->kirim('POST', "/dpa/{$belanja->id}/kunci", user: $this->bud)->assertOk();
        $this->kirim('POST', "/dpa/{$belanja->id}/kunci", user: $this->bud)->assertUnprocessable();

        // detail: rincian, koefisien, RAK, pengesah, riwayat
        $this->halaman("/dpa/{$belanja->id}", $this->pa)->assertOk()
            ->assertSee('DPA/A.1/1.01.0.00.0.00.01.0000/01/2026')->assertSee('Narasumber')->assertSee('2 Orang × 3 Hari')
            ->assertSee('999.000,00')->assertSee('id="dpa_pengesah"', false)->assertSee('Kepala BKAD')
            ->assertSee('Periksa ulang')->assertSee('DPA aktif')->assertDontSee('id="dpa_ajukan"', false);
    }

    public function test_cakupan_unit_dan_syarat_pembentukan(): void
    {
        // jadwal belum dikunci
        $this->kirim('POST', "/dpa/bentuk/{$this->jadwal}", user: $this->admin)->assertUnprocessable()
            ->assertJsonPath('message', 'Jadwal "Renja 2026" belum dikunci. DPA dibentuk dari anggaran yang sudah ditetapkan & dikunci (menu Penetapan Anggaran).');

        // jadwal tahap Renja tidak memiliki DPA
        $renja = $this->buatJadwal('Renja Dikunci', 'RENJA', 'dikunci');
        $this->kirim('POST', "/dpa/bentuk/$renja", user: $this->admin)->assertUnprocessable()
            ->assertJsonPath('message', 'Jadwal "Renja Dikunci" bukan tahap penganggaran (APBD murni/pergeseran/perubahan); tidak memiliki DPA.');

        $this->kunciAnggaran();
        $this->kirim('POST', "/dpa/bentuk/{$this->jadwal}", user: $this->admin)->assertOk();
        $belanja = Dpa::where('jenis', 'belanja')->sole();

        // PA unit lain tidak melihat & tidak dapat memproses DPA unit A
        $paB = $this->userUnit('pa-kpa', $this->unitB);
        $this->kirim('GET', '/dpa/data?draw=1', user: $paB)->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->halaman("/dpa/{$belanja->id}", $paB)->assertNotFound();
        $this->kirim('POST', "/dpa/{$belanja->id}/ajukan", user: $paB)->assertNotFound();
        $this->kirim('GET', '/dpa/data?draw=1', user: $this->pa)->assertOk()->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('data.0._aksi.ajukan', route('dpa.aksi', [$belanja->id, 'ajukan']));
        $this->kirim('GET', '/dpa/data?draw=1&filter[jenis]=pendapatan', user: $this->pa)->assertJsonPath('recordsTotal', 1);

        // urutan status: verifikasi/sahkan hanya dari status asalnya
        $this->kirim('POST', "/dpa/{$belanja->id}/verifikasi", user: $this->verifikator)->assertUnprocessable();
        $this->kirim('POST', "/dpa/{$belanja->id}/ajukan", user: $this->pa)->assertOk();
        $this->kirim('POST', "/dpa/{$belanja->id}/sahkan", user: $this->bud)->assertUnprocessable();
        $this->kirim('POST', "/dpa/{$belanja->id}/verifikasi", user: $this->verifikator)->assertOk();
    }
}
