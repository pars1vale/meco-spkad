<?php

namespace Tests\Feature\StandarHarga;

use App\Models\Referensi\Akun;
use App\Models\StandarHarga\StandarHarga;
use App\Models\User;
use Database\Seeders\ReferensiSistemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Langkah 7b: kelompok standar harga & standar harga (+ rekening belanja). */
class StandarHargaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $kelompok;

    private int $satuan;

    private int $akunBelanja6;

    private int $akunBelanja5;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, ReferensiSistemSeeder::class]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin-anggaran');

        $this->kelompok = DB::table('kelompok_standar_harga')->insertGetId(['kode_kel_standar_harga' => '1.1.12.01.03.0007', 'nama_kel_standar_harga' => 'Kertas']);
        $this->satuan = DB::table('satuan')->insertGetId(['nama_satuan' => 'Rim']);

        $akun = fn (string $kode, int $level, ?int $induk) => Akun::query()->forceCreate([
            'id_induk' => $induk, 'tahun_anggaran' => 2026, 'kode_akun' => $kode, 'nama_akun' => "Akun $kode", 'level' => $level, 'jenis_akun' => 'belanja',
        ])->id;
        $l1 = $akun('5', 1, null);
        $l2 = $akun('5.1', 2, $l1);
        $l3 = $akun('5.1.02', 3, $l2);
        $l4 = $akun('5.1.02.01', 4, $l3);
        $this->akunBelanja5 = $akun('5.1.02.01.001', 5, $l4);
        $this->akunBelanja6 = $akun('5.1.02.01.001.00024', 6, $this->akunBelanja5);
    }

    private function kirim(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->actingAs($this->admin)->withSession(['tahun_anggaran' => 2026])->json($method, $uri, $data);
    }

    private function item(array $ubah = []): array
    {
        return $ubah + [
            'id_kel_standar_harga' => $this->kelompok, 'tipe_standar_harga' => 'SSH', 'kode_standar_harga' => null,
            'nama_standar_harga' => 'Kertas HVS A4 70 gram', 'id_satuan' => $this->satuan, 'harga' => 55000,
            'spesifikasi' => 'A4 70 gr', 'jenis_produk' => null, 'tkdn' => 40, 'is_pdn' => 1, 'ket_teks' => null, 'active' => 1,
            'rekening' => [$this->akunBelanja6],
        ];
    }

    public function test_halaman_tampil(): void
    {
        foreach (['kelompok', 'item'] as $h) {
            $this->actingAs($this->admin)->withSession(['tahun_anggaran' => 2026])->get("/standar-harga/$h")->assertOk();
            $this->kirim('GET', "/standar-harga/$h/data?draw=1")->assertOk();
        }
    }

    public function test_kode_otomatis_berurutan_dan_rekening_tersimpan(): void
    {
        $a = $this->kirim('POST', '/standar-harga/item', $this->item())->assertCreated()->json('id');
        $b = $this->kirim('POST', '/standar-harga/item', $this->item(['nama_standar_harga' => 'Kertas F4']))->assertCreated()->json('id');

        $this->assertSame('1.1.12.01.03.0007.00001', StandarHarga::find($a)->kode_standar_harga);
        $this->assertSame('1.1.12.01.03.0007.00002', StandarHarga::find($b)->kode_standar_harga);
        $this->assertSame(2026, StandarHarga::find($a)->tahun_anggaran);
        $this->assertSame([$this->akunBelanja6], StandarHarga::find($a)->akunBelanja()->pluck('akun.id')->all());

        $this->kirim('GET', "/standar-harga/item/$a")
            ->assertJsonPath('data.rekening', [$this->akunBelanja6])
            ->assertJsonPath("teks.rekening.{$this->akunBelanja6}", '5.1.02.01.001.00024 – Akun 5.1.02.01.001.00024')
            ->assertJsonPath('teks.id_satuan', 'Rim');

        $this->kirim('GET', '/standar-harga/item/data?draw=1&filter[akun]='.$this->akunBelanja6)
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('data.0.akun_belanja_count', 1)
            ->assertJsonPath('data.0.satuan.nama_satuan', 'Rim');

        $this->kirim('GET', '/standar-harga/kelompok/data?draw=1')->assertJsonPath('data.0.jumlah_item', 2);

        // ubah: lepas semua rekening
        $this->kirim('PUT', "/standar-harga/item/$a", $this->item(['kode_standar_harga' => '1.1.12.01.03.0007.00001', 'rekening' => []]))->assertOk();
        $this->assertSame(0, StandarHarga::find($a)->akunBelanja()->count());
    }

    public function test_aturan_kode_dan_rekening(): void
    {
        $this->kirim('POST', '/standar-harga/item', $this->item(['kode_standar_harga' => '9.9.00001']))
            ->assertUnprocessable()->assertJsonPath('message', 'Kode harus diawali kode kelompok "1.1.12.01.03.0007.".');

        $this->kirim('POST', '/standar-harga/item', $this->item(['kode_standar_harga' => '1.1.12.01.03.0007.00099']))->assertCreated();
        $this->kirim('POST', '/standar-harga/item', $this->item(['kode_standar_harga' => '1.1.12.01.03.0007.00099']))
            ->assertUnprocessable()->assertJsonPath('message', 'Kode standar harga "1.1.12.01.03.0007.00099" sudah ada pada TA 2026.');

        // urut otomatis melanjutkan nomor terbesar
        $id = $this->kirim('POST', '/standar-harga/item', $this->item())->assertCreated()->json('id');
        $this->assertSame('1.1.12.01.03.0007.00100', StandarHarga::find($id)->kode_standar_harga);

        $this->kirim('POST', '/standar-harga/item', $this->item(['rekening' => [$this->akunBelanja5]]))
            ->assertUnprocessable()->assertJsonPath('message', 'Rekening belanja harus akun belanja level 6 (sub rincian objek) TA 2026.');

        $this->kirim('POST', '/standar-harga/item', $this->item(['harga' => -1, 'tkdn' => 120]))
            ->assertUnprocessable()->assertJsonValidationErrors(['harga', 'tkdn']);
    }

    public function test_kelompok_tidak_bisa_dihapus_bila_dipakai(): void
    {
        $this->kirim('POST', '/standar-harga/item', $this->item())->assertCreated();

        $this->kirim('DELETE', "/standar-harga/kelompok/{$this->kelompok}")
            ->assertUnprocessable()->assertJsonPath('message', '"1.1.12.01.03.0007 – Kertas" tidak dapat dihapus karena masih dipakai oleh data lain.');

        $this->kirim('POST', '/standar-harga/kelompok', ['kode_kel_standar_harga' => '1.1.12.01.03.0007', 'nama_kel_standar_harga' => 'Ganda'])
            ->assertUnprocessable()->assertJsonValidationErrors('kode_kel_standar_harga');
    }

    public function test_hapus_item_menghapus_pivot_rekening(): void
    {
        $id = $this->kirim('POST', '/standar-harga/item', $this->item())->assertCreated()->json('id');

        $this->kirim('DELETE', "/standar-harga/item/$id")->assertOk();
        $this->assertDatabaseCount('standar_harga_rek_belanja', 0);
    }
}
