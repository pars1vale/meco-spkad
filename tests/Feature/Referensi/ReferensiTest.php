<?php

namespace Tests\Feature\Referensi;

use App\Models\Referensi\Akun;
use App\Models\Referensi\SubKegiatan;
use App\Models\Referensi\Urusan;
use App\Models\User;
use Database\Seeders\ReferensiSistemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Langkah 7a: halaman data master Referensi (pola MasterDataController). */
class ReferensiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, ReferensiSistemSeeder::class]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin-anggaran');
    }

    private function sebagai(User $user): static
    {
        return $this->actingAs($user)->withSession(['tahun_anggaran' => 2026]);
    }

    private function kirim(string $method, string $uri, array $data = [], ?User $user = null): TestResponse
    {
        return $this->sebagai($user ?? $this->admin)->json($method, $uri, $data);
    }

    // ---------------------------------------------------------------- umum

    public function test_semua_halaman_referensi_tampil(): void
    {
        foreach (['urusan', 'bidang-urusan', 'program', 'kegiatan', 'sub-kegiatan', 'akun', 'sumber-dana', 'satuan', 'wilayah',
            'label-prioritas', 'label-spm', 'mapping-spm', 'label-kemiskinan', 'mapping-kemiskinan', 'pangkat-golongan', 'jabatan'] as $h) {
            $this->sebagai($this->admin)->get("/referensi/$h")->assertOk()->assertSee('window.MasterData', false);
            $this->kirim('GET', "/referensi/$h/data?draw=1&start=0&length=10")->assertOk()->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
            $this->kirim('GET', "/referensi/$h/opsi?q=")->assertOk()->assertJsonStructure(['results']);
        }
    }

    public function test_permission_per_aksi(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator-skpd'); // referensi.view saja

        $this->sebagai($operator)->get('/referensi/satuan')->assertOk()->assertDontSee('id="md_tambah"', false);
        $this->kirim('POST', '/referensi/satuan', ['nama_satuan' => 'Unit'], $operator)->assertForbidden();

        $tanpaRole = User::factory()->create();
        $this->sebagai($tanpaRole)->get('/referensi/satuan')->assertForbidden();
    }

    public function test_pesan_validasi_bahasa_indonesia(): void
    {
        $this->kirim('POST', '/referensi/satuan', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.nama_satuan.0', 'Nama satuan wajib diisi.');
    }

    // ---------------------------------------------------------------- nomenklatur

    private function buatUrusan(string $kode = '1', int $dari = 2025): int
    {
        return $this->kirim('POST', '/referensi/urusan', [
            'kode_urusan' => $kode, 'nama_urusan' => "Urusan $kode", 'active' => 1, 'berlaku_dari' => $dari,
        ])->assertCreated()->json('id');
    }

    public function test_nomenklatur_kode_anak_dan_kode_lengkap(): void
    {
        $urusan = $this->buatUrusan();

        $this->kirim('POST', '/referensi/bidang-urusan', ['id_urusan' => $urusan, 'kode_bidang_urusan' => '2.01', 'nama_bidang_urusan' => 'X', 'active' => 1, 'berlaku_dari' => 2025])
            ->assertUnprocessable()->assertJsonPath('message', 'Kode harus diawali kode urusan "1.".');

        $bidang = $this->kirim('POST', '/referensi/bidang-urusan', ['id_urusan' => $urusan, 'kode_bidang_urusan' => '1.01', 'nama_bidang_urusan' => 'Pendidikan', 'active' => 1, 'berlaku_dari' => 2025])->assertCreated()->json('id');
        $program = $this->kirim('POST', '/referensi/program', ['id_bidang_urusan' => $bidang, 'kode_program' => '1.01.02', 'nama_program' => 'P', 'active' => 1, 'berlaku_dari' => 2025])->assertCreated()->json('id');
        $kegiatan = $this->kirim('POST', '/referensi/kegiatan', ['id_program' => $program, 'kode_kegiatan' => '1.01.02.2.01', 'nama_kegiatan' => 'K', 'active' => 1, 'berlaku_dari' => 2025])->assertCreated()->json('id');
        $sub = $this->kirim('POST', '/referensi/sub-kegiatan', ['id_kegiatan' => $kegiatan, 'kode_sub_kegiatan' => '0001', 'nama_sub_kegiatan' => 'S', 'active' => 1, 'berlaku_dari' => 2025])->assertCreated()->json('id');

        $this->assertSame('1.01.02.2.01.0001', SubKegiatan::find($sub)->kode_lengkap);

        $this->kirim('GET', "/referensi/sub-kegiatan/$sub")
            ->assertJsonPath('data.kode_sub_kegiatan', '0001')
            ->assertJsonPath('teks.id_kegiatan', '1.01.02.2.01 – K');
    }

    public function test_nomenklatur_masa_berlaku(): void
    {
        $urusan = $this->buatUrusan('1', 2026);

        $this->kirim('POST', '/referensi/bidang-urusan', ['id_urusan' => $urusan, 'kode_bidang_urusan' => '1.01', 'nama_bidang_urusan' => 'X', 'active' => 1, 'berlaku_dari' => 2025])
            ->assertUnprocessable()->assertJsonPath('message', 'Masa berlaku harus di dalam masa berlaku urusan (2026–sekarang).');

        $this->kirim('POST', '/referensi/urusan', ['kode_urusan' => '1', 'nama_urusan' => 'Ganda', 'active' => 1, 'berlaku_dari' => 2027])
            ->assertUnprocessable()->assertJsonPath('message', 'Kode "1" sudah dipakai pada masa berlaku yang beririsan.');

        // urusan lama yang sudah berakhir: tidak tampil di TA 2026 kecuali filter berlaku=semua
        $this->kirim('POST', '/referensi/urusan', ['kode_urusan' => '9', 'nama_urusan' => 'Lama', 'active' => 1, 'berlaku_dari' => 2020, 'berlaku_sampai' => 2024])->assertCreated();
        $this->kirim('GET', '/referensi/urusan/data?draw=1&filter[berlaku]=tahun')->assertJsonPath('recordsTotal', 1);
        $this->kirim('GET', '/referensi/urusan/data?draw=1&filter[berlaku]=semua')->assertJsonPath('recordsTotal', 2);
        $this->assertCount(1, $this->kirim('GET', '/referensi/urusan/opsi')->json('results'));

        $this->kirim('POST', '/referensi/urusan', ['kode_urusan' => '8', 'nama_urusan' => 'Salah', 'active' => 1, 'berlaku_dari' => 2026, 'berlaku_sampai' => 2025])
            ->assertUnprocessable()->assertJsonPath('message', 'Tahun "berlaku sampai" tidak boleh sebelum "berlaku dari".');
    }

    public function test_hapus_masih_dipakai_dan_hapus_banyak_semua_atau_tidak(): void
    {
        $dipakai = $this->buatUrusan('1');
        $bebas = $this->buatUrusan('2');
        $this->kirim('POST', '/referensi/bidang-urusan', ['id_urusan' => $dipakai, 'kode_bidang_urusan' => '1.01', 'nama_bidang_urusan' => 'X', 'active' => 1, 'berlaku_dari' => 2025])->assertCreated();

        $this->kirim('DELETE', "/referensi/urusan/$dipakai")
            ->assertUnprocessable()->assertJsonPath('message', '"1 – Urusan 1" tidak dapat dihapus karena masih dipakai oleh data lain.');

        $this->kirim('POST', '/referensi/urusan/hapus-banyak', ['ids' => [$bebas, $dipakai]])->assertUnprocessable();
        $this->assertSame(2, Urusan::count(), 'tidak ada yang terhapus');

        $this->kirim('POST', '/referensi/urusan/hapus-banyak', ['ids' => [$bebas]])->assertOk()->assertJsonPath('message', '1 data berhasil dihapus.');
        $this->assertSame(1, Urusan::count());
    }

    // ---------------------------------------------------------------- akun

    public function test_akun_level_dan_jenis_dari_induk(): void
    {
        $flag = array_fill_keys(array_keys(\App\Services\Referensi\AkunService::FLAG), 0);
        $akun = fn (array $d) => $this->kirim('POST', '/referensi/akun', $d + $flag + ['active' => 1]);

        $belanja = $akun(['kode_akun' => '5', 'nama_akun' => 'Belanja'])->assertCreated()->json('id');
        $operasi = $akun(['id_induk' => $belanja, 'kode_akun' => '5.1', 'nama_akun' => 'Belanja Operasi'])->assertCreated()->json('id');

        $this->assertSame(['level' => 2, 'jenis_akun' => 'belanja', 'tahun_anggaran' => 2026], Akun::find($operasi)->only('level', 'jenis_akun', 'tahun_anggaran'));

        $akun(['id_induk' => $belanja, 'kode_akun' => '4.1', 'nama_akun' => 'Salah'])
            ->assertUnprocessable()->assertJsonPath('message', 'Kode akun harus diawali kode induk "5.".');
        $akun(['kode_akun' => '5.2', 'nama_akun' => 'Tanpa induk'])
            ->assertUnprocessable()->assertJsonPath('message', 'Akun tanpa induk hanya untuk level 1 (kode satu segmen, mis. 5). Pilih akun induk.');
        $akun(['id_induk' => $belanja, 'kode_akun' => '5.1', 'nama_akun' => 'Ganda'])
            ->assertUnprocessable()->assertJsonPath('message', 'Kode akun "5.1" sudah ada pada TA 2026.');
        $akun(['kode_akun' => '5.x', 'nama_akun' => 'Format'])
            ->assertUnprocessable()->assertJsonValidationErrors('kode_akun');

        $this->kirim('GET', '/referensi/akun/data?draw=1&filter[level]=2')->assertJsonPath('recordsTotal', 1);
    }

    // ---------------------------------------------------------------- lainnya

    public function test_jabatan_sistem_terkunci(): void
    {
        $pa = \App\Models\Referensi\Jabatan::where('kode', 'PA')->value('id');

        $this->kirim('DELETE', "/referensi/jabatan/$pa")->assertUnprocessable()->assertJsonPath('message', 'Jabatan sistem "Pengguna Anggaran" tidak dapat dihapus.');
        $this->kirim('PUT', "/referensi/jabatan/$pa", ['kode' => 'PX', 'nama_jabatan' => 'X'])->assertUnprocessable();
        $this->kirim('PUT', "/referensi/jabatan/$pa", ['nama_jabatan' => 'Pengguna Anggaran (PA)'])->assertOk();

        $baru = $this->kirim('POST', '/referensi/jabatan', ['kode' => 'staf_keu', 'nama_jabatan' => 'Staf Keuangan'])->assertCreated()->json('id');
        $this->assertDatabaseHas('jabatan', ['id' => $baru, 'kode' => 'STAF_KEU']);
        $this->kirim('DELETE', "/referensi/jabatan/$baru")->assertOk();
    }

    public function test_wilayah_bertingkat(): void
    {
        $daerah = $this->kirim('POST', '/referensi/wilayah', ['jenis' => 'daerah', 'kode_wilayah' => '604', 'nama_wilayah' => 'Yahukimo'])->assertCreated()->json('id');

        $this->kirim('POST', '/referensi/wilayah', ['jenis' => 'kampung', 'id_induk' => $daerah, 'kode_wilayah' => '1', 'nama_wilayah' => 'X'])
            ->assertUnprocessable()->assertJsonPath('message', 'Kampung/kelurahan/desa wajib memiliki induk berjenis distrik/kecamatan.');

        $distrik = $this->kirim('POST', '/referensi/wilayah', ['jenis' => 'distrik', 'id_induk' => $daerah, 'kode_wilayah' => '5940', 'nama_wilayah' => 'Dekai'])->assertCreated()->json('id');
        $this->kirim('POST', '/referensi/wilayah', ['jenis' => 'kampung', 'id_induk' => $distrik, 'kode_wilayah' => '71334', 'nama_wilayah' => 'Dekai'])->assertCreated();

        $this->kirim('GET', '/referensi/wilayah/data?draw=1&filter[jenis]=distrik')
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.jenis_teks', 'Distrik')
            ->assertJsonPath('data.0.induk.nama_wilayah', 'Yahukimo');
    }

    public function test_mapping_spm_unik_dan_sub_kegiatan_harus_berlaku(): void
    {
        $label = $this->kirim('POST', '/referensi/label-spm', ['abjad_spm' => 'A', 'spm_teks' => 'Pendidikan', 'kode_layanan' => '1', 'layanan_teks' => 'PAUD', 'set_prov' => 0, 'is_kab_kota' => 1, 'active' => 1])->assertCreated()->json('id');

        $urusan = $this->buatUrusan();
        $bidang = $this->kirim('POST', '/referensi/bidang-urusan', ['id_urusan' => $urusan, 'kode_bidang_urusan' => '1.01', 'nama_bidang_urusan' => 'B', 'active' => 1, 'berlaku_dari' => 2025])->json('id');
        $program = $this->kirim('POST', '/referensi/program', ['id_bidang_urusan' => $bidang, 'kode_program' => '1.01.02', 'nama_program' => 'P', 'active' => 1, 'berlaku_dari' => 2025])->json('id');
        $kegiatan = $this->kirim('POST', '/referensi/kegiatan', ['id_program' => $program, 'kode_kegiatan' => '1.01.02.2.01', 'nama_kegiatan' => 'K', 'active' => 1, 'berlaku_dari' => 2025])->json('id');
        $sub = $this->kirim('POST', '/referensi/sub-kegiatan', ['id_kegiatan' => $kegiatan, 'kode_sub_kegiatan' => '0001', 'nama_sub_kegiatan' => 'S', 'active' => 1, 'berlaku_dari' => 2025])->json('id');
        $subLama = $this->kirim('POST', '/referensi/sub-kegiatan', ['id_kegiatan' => $kegiatan, 'kode_sub_kegiatan' => '0002', 'nama_sub_kegiatan' => 'Lama', 'active' => 1, 'berlaku_dari' => 2025, 'berlaku_sampai' => 2025])->json('id');

        $this->kirim('POST', '/referensi/mapping-spm', ['id_spm_label' => $label, 'id_sub_kegiatan' => $sub, 'active' => 1])->assertCreated();
        $this->kirim('POST', '/referensi/mapping-spm', ['id_spm_label' => $label, 'id_sub_kegiatan' => $sub, 'active' => 1])
            ->assertUnprocessable()->assertJsonPath('message', 'Pemetaan label dan sub kegiatan ini sudah ada.');
        $this->kirim('POST', '/referensi/mapping-spm', ['id_spm_label' => $label, 'id_sub_kegiatan' => $subLama, 'active' => 1])
            ->assertUnprocessable()->assertJsonPath('message', 'Sub kegiatan tidak berlaku pada TA 2026.');

        $this->kirim('GET', '/referensi/mapping-spm/data?draw=1')
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.kode_sub', '1.01.02.2.01.0001')
            ->assertJsonPath('data.0.label_teks', '1 – PAUD');
    }
}
