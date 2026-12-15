<?php

namespace Tests\Feature\Penganggaran;

use App\Models\Penganggaran\RkaPembiayaan;
use App\Models\Penganggaran\RkaPendapatan;
use App\Models\Penganggaran\SubKegBl;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/** Langkah 8e: kotak masuk Verifikasi TAPD. */
class VerifikasiTapdTest extends PenganggaranTestCase
{
    private User $verifikator;

    private int $renja;

    private int $pendapatan;

    private int $pembiayaan;

    private int $draft;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('jadwal')->where('id', $this->jadwal)->update(['allow_rincian_belanja' => true]);
        // TAPD yang memverifikasi harus tertaut pegawai (approval_log.id_pegawai)
        $this->verifikator = $this->userUnit('tapd', $this->unitB);

        $akun = fn (string $kode, string $jenis) => DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => $kode,
            'nama_akun' => "Akun $kode", 'level' => 6, 'jenis_akun' => $jenis]);
        $akunPdpt = $akun('4.1.01.01.01.0001', 'pendapatan');
        $akunBiaya = $akun('6.2.02.01.01.0001', 'pembiayaan');

        $this->renja = $this->buat();
        $this->lengkapi($this->renja);
        $this->draft = $this->buat('0002');
        $this->pendapatan = $this->kirim('POST', '/penganggaran/rka-pendapatan', ['id_unit' => $this->unitA, 'id_akun' => $akunPdpt, 'uraian' => 'Retribusi pasar', 'nilai' => 5000000])->assertCreated()->json('id');
        $this->pembiayaan = $this->kirim('POST', '/penganggaran/rka-pembiayaan', ['id_unit' => $this->unitA, 'id_akun' => $akunBiaya, 'uraian' => 'Penyertaan modal', 'nilai' => 7000000])->assertCreated()->json('id');

        $this->kirim('POST', "/penganggaran/renja/{$this->renja}/ajukan", user: $this->pa)->assertOk();
        $this->kirim('POST', "/penganggaran/rka-pendapatan/{$this->pendapatan}/ajukan", user: $this->pa)->assertOk();
        $this->kirim('POST', "/penganggaran/rka-pembiayaan/{$this->pembiayaan}/ajukan", user: $this->pa)->assertOk();
    }

    private function halaman(string $uri, User $user)
    {
        return $this->actingAs($user)->withSession(['tahun_anggaran' => self::TAHUN])->get($uri);
    }

    public function test_kotak_masuk_gabungan_dan_filter(): void
    {
        $this->halaman('/penganggaran/verifikasi', $this->verifikator)->assertOk()->assertSee('Verifikasi TAPD');

        // draft tidak masuk; urut default: waktu diajukan
        $r = $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&filter[status]=menunggu', user: $this->verifikator)->assertOk()->assertJsonPath('recordsTotal', 3);
        $this->assertEqualsCanonicalizing(["sub_keg_bl-{$this->renja}", "rka_pendapatan-{$this->pendapatan}", "rka_pembiayaan-{$this->pembiayaan}"], array_column($r->json('data'), 'id'));
        $baris = collect($r->json('data'))->keyBy('id');
        $this->assertSame('Sub Kegiatan & RKA Belanja', $baris["sub_keg_bl-{$this->renja}"]['jenis_teks']);
        $this->assertSame('1.01.02.2.01.0001 Sub 0001', $baris["sub_keg_bl-{$this->renja}"]['dokumen_teks']);
        $this->assertEquals(100000000, $baris["sub_keg_bl-{$this->renja}"]['nilai']);
        $this->assertSame('RKA Pembiayaan (pengeluaran)', $baris["rka_pembiayaan-{$this->pembiayaan}"]['jenis_teks']);
        $this->assertSame('4.1.01.01.01.0001 Akun 4.1.01.01.01.0001 – Retribusi pasar', $baris["rka_pendapatan-{$this->pendapatan}"]['dokumen_teks']);
        $this->assertSame(['detail', 'verifikasi', 'tolak'], array_keys($baris["rka_pendapatan-{$this->pendapatan}"]['_aksi']));

        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&filter[jenis]=rka_pendapatan', user: $this->verifikator)->assertJsonPath('recordsTotal', 1);
        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&filter[status]=divalidasi', user: $this->verifikator)->assertJsonPath('recordsTotal', 0);
        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&filter[unit]='.$this->unitB, user: $this->verifikator)->assertJsonPath('recordsTotal', 0);
        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&search[value]=Retribusi', user: $this->verifikator)->assertJsonPath('recordsFiltered', 1);
        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&columns[0][data]=nilai&order[0][column]=0&order[0][dir]=desc', user: $this->verifikator)
            ->assertJsonPath('data.0.id', "sub_keg_bl-{$this->renja}");

        // halaman periksa tiap jenis
        $this->halaman("/penganggaran/verifikasi/sub_keg_bl/{$this->renja}", $this->verifikator)->assertOk()
            ->assertSee('Rincian per Akun')->assertSee('id="vf_verifikasi"', false)->assertSee('id="vf_tolak"', false)->assertDontSee('id="vf_validasi"', false);
        $this->halaman("/penganggaran/verifikasi/rka_pembiayaan/{$this->pembiayaan}", $this->verifikator)->assertOk()->assertSee('Penyertaan modal')->assertSee('(Pengeluaran)');
        $this->halaman('/penganggaran/verifikasi/sub_keg_bl/999999', $this->verifikator)->assertNotFound();
        $this->halaman('/penganggaran/verifikasi/dpa/1', $this->verifikator)->assertNotFound();
    }

    public function test_alur_verifikasi_validasi_tolak(): void
    {
        $url = fn (string $jenis, int $id, string $aksi) => "/penganggaran/verifikasi/$jenis/$id/$aksi";

        // validasi harus lewat verifikasi dulu
        $this->kirim('POST', $url('sub_keg_bl', $this->renja, 'validasi'), user: $this->verifikator)->assertUnprocessable()
            ->assertJsonPath('message', 'Aksi "validasi" tidak dapat dilakukan: status dokumen saat ini "diajukan" (harus verifikasi_tapd).');
        $this->kirim('POST', $url('sub_keg_bl', $this->renja, 'verifikasi'), user: $this->verifikator)->assertOk()
            ->assertJsonPath('message', '"1.01.02.2.01.0001 – Sub 0001" sedang diverifikasi TAPD.');
        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&filter[jenis]=sub_keg_bl', user: $this->verifikator)
            ->assertJsonPath('data.0.status_teks', 'Diverifikasi TAPD')->assertJsonPath('data.0._aksi.validasi', route('penganggaran.verifikasi.aksi', ['sub_keg_bl', $this->renja, 'validasi']));
        $this->kirim('POST', $url('sub_keg_bl', $this->renja, 'validasi'), user: $this->verifikator)->assertOk();
        $this->assertSame('divalidasi', SubKegBl::find($this->renja)->status);
        $this->assertSame(['ajukan', 'verifikasi', 'validasi'], SubKegBl::find($this->renja)->approvalLogs->pluck('langkah')->all());
        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&filter[status]=menunggu', user: $this->verifikator)->assertJsonPath('recordsTotal', 2);
        $this->halaman("/penganggaran/renja/{$this->renja}/detail", $this->operator)->assertOk()->assertSee('Divalidasi')->assertSee('data-riwayat="validasi"', false);

        // tolak: alasan wajib; pengusul melihat alasan, memperbaiki, lalu mengajukan ulang
        $this->kirim('POST', $url('rka_pendapatan', $this->pendapatan, 'tolak'), user: $this->verifikator)->assertUnprocessable()->assertJsonPath('message', 'Alasan wajib diisi.');
        $this->kirim('POST', $url('rka_pendapatan', $this->pendapatan, 'tolak'), ['alasan' => 'Dasar hukum tarif belum dilampirkan'], $this->verifikator)->assertOk();
        $this->assertSame('ditolak', RkaPendapatan::find($this->pendapatan)->status);
        $this->kirim('GET', '/penganggaran/rka-pendapatan/data?draw=1')->assertJsonPath('data.0.status_teks', 'Ditolak: Dasar hukum tarif belum dilampirkan')
            ->assertJsonPath('data.0._boleh.edit', true);
        $this->halaman("/penganggaran/verifikasi/rka_pendapatan/{$this->pendapatan}", $this->verifikator)->assertSee('Dasar hukum tarif belum dilampirkan')->assertDontSee('class="btn btn-primary btn-sm vf-aksi"', false);
        $this->kirim('POST', "/penganggaran/rka-pendapatan/{$this->pendapatan}/ajukan", user: $this->pa)->assertOk();
        $this->assertSame('diajukan', RkaPendapatan::find($this->pendapatan)->status);

        // tolak juga boleh dari verifikasi_tapd
        $this->kirim('POST', $url('rka_pembiayaan', $this->pembiayaan, 'verifikasi'), user: $this->verifikator)->assertOk();
        $this->kirim('POST', $url('rka_pembiayaan', $this->pembiayaan, 'tolak'), ['alasan' => 'Belum ada perda penyertaan modal'], $this->verifikator)->assertOk();
        $this->assertSame('ditolak', RkaPembiayaan::find($this->pembiayaan)->status);

        // jadwal dikunci: tidak ada aksi lagi
        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'dikunci']);
        $this->kirim('POST', $url('rka_pendapatan', $this->pendapatan, 'verifikasi'), user: $this->verifikator)->assertUnprocessable()
            ->assertJsonPath('message', 'Jadwal "Renja 2026" sudah dikunci.');
    }

    public function test_izin_cakupan_dan_pemisahan_tugas(): void
    {
        foreach ([$this->operator, $this->pa] as $u) {
            $this->halaman('/penganggaran/verifikasi', $u)->assertForbidden();
            $this->kirim('POST', "/penganggaran/verifikasi/sub_keg_bl/{$this->renja}/verifikasi", user: $u)->assertForbidden();
        }

        // hanya berhak verifikasi pendapatan: jenis lain tidak tampil & tidak dapat dibuka
        Role::create(['name' => 'verif-pendapatan'])->givePermissionTo(['rka-pendapatan.verifikasi', 'data.semua-unit']);
        $terbatas = $this->userUnit('verif-pendapatan', $this->unitB);
        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1', user: $terbatas)->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.id', "rka_pendapatan-{$this->pendapatan}");
        $this->kirim('GET', '/penganggaran/verifikasi/data?draw=1&filter[jenis]=sub_keg_bl', user: $terbatas)->assertJsonPath('recordsTotal', 0);
        $this->halaman("/penganggaran/verifikasi/sub_keg_bl/{$this->renja}", $terbatas)->assertForbidden();
        $this->kirim('POST', "/penganggaran/verifikasi/sub_keg_bl/{$this->renja}/verifikasi", user: $terbatas)->assertForbidden();
        $this->kirim('POST', "/penganggaran/verifikasi/rka_pendapatan/{$this->pendapatan}/verifikasi", user: $terbatas)->assertOk();

        // pemisahan tugas: pegawai yang mengajukan tidak boleh memverifikasi
        $this->pa->assignRole('tapd');
        $this->kirim('POST', "/penganggaran/verifikasi/sub_keg_bl/{$this->renja}/verifikasi", user: $this->pa)->assertUnprocessable()
            ->assertJsonPath('message', 'Pemisahan tugas: Anda tidak dapat memproses dokumen yang Anda ajukan sendiri.');

        // akun TAPD tanpa pegawai
        $this->kirim('POST', "/penganggaran/verifikasi/sub_keg_bl/{$this->renja}/verifikasi", user: $this->tapd)->assertUnprocessable()
            ->assertJsonPath('message', 'Akun Anda belum tertaut ke data pegawai aktif TA 2026. Hubungi admin untuk menautkannya di Manajemen User.');

        // tahun lain: dokumen tidak tampil
        $this->actingAs($this->verifikator)->withSession(['tahun_anggaran' => 2027])->json('GET', '/penganggaran/verifikasi/data?draw=1')->assertJsonPath('recordsTotal', 0);
    }
}
