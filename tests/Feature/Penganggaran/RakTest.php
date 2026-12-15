<?php

namespace Tests\Feature\Penganggaran;

use App\Models\Penganggaran\RakRincian;
use App\Services\Penganggaran\RakService;
use Illuminate\Support\Facades\DB;

/** Langkah 8c: anggaran kas (RAK) per bulan per rincian. */
class RakTest extends PenganggaranTestCase
{
    private int $id;

    private int $r1;

    private int $r2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRka();
        DB::table('jadwal')->where('id', $this->jadwal)->update(['allow_rak' => true]);

        $this->id = $this->dokumen('5000000', ['DAU' => '5000000']);
        $sub = $this->kelompok($this->id, 'subtitle', 'Rapat');
        $this->r1 = $this->kirim('POST', "/penganggaran/rka-belanja/{$this->id}/rincian", $this->dataRincian($this->id, $sub))->assertCreated()->json('id'); // 999.000
        $this->r2 = $this->kirim('POST', "/penganggaran/rka-belanja/{$this->id}/rincian", $this->dataRincian($this->id, $sub, [
            'ppn_persen' => 0, 'koefisien' => [['volume' => '6.6666', 'id_satuan' => $this->satuan['OH']]],
        ]))->assertCreated()->json('id'); // 6,6666 × 150.000 = 999.990
    }

    private function bulan(array $nilai): array
    {
        return array_replace(array_fill(1, 12, 0), $nilai);
    }

    public function test_bagi_rata_dalam_sen(): void
    {
        $this->assertSame(['0.00', '0.00', '333333.33', '333333.33', '333333.34'], array_slice(RakService::rata('1000000.00', 3, 5), 0, 5));
        $h = RakService::rata('100.00');
        $this->assertSame(['8.33', '8.37'], [$h[1], $h[12]]);
        $this->assertSame('100.00', array_reduce($h, fn ($a, $v) => bcadd($a, $v, 2), '0'));
    }

    public function test_halaman_dan_daftar(): void
    {
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/penganggaran/rak')->assertOk()->assertSee('Anggaran Kas (RAK)');
        $this->kirim('GET', '/penganggaran/rak/data?draw=1&columns[0][data]=total_rak&order[0][column]=0&order[0][dir]=desc')->assertOk()
            ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.total_rak', '0.00')->assertJsonPath('data.0.selisih', '1998990.00');
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get("/penganggaran/rak/{$this->id}")
            ->assertOk()->assertSee('2 rincian belum sesuai')->assertSee('rak_simpan', false);
    }

    public function test_simpan_dan_bagi_rata(): void
    {
        // Σ tidak sama: ditolak seluruhnya
        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", ['nilai' => [
            $this->r1 => $this->bulan([1 => 500000, 2 => 499000]),
            $this->r2 => $this->bulan([1 => 1]),
        ]])->assertUnprocessable()->assertJsonPath('message', 'Jumlah RAK harus sama dengan total rincian: Narasumber: RAK Rp 1,00, rincian Rp 999.990,00.');
        $this->assertSame(0, RakRincian::count());

        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", ['nilai' => [$this->r1 => $this->bulan([1 => 500000, 2 => -1])]])->assertUnprocessable();
        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", ['nilai' => [$this->r1 => [13 => 999000]]])
            ->assertUnprocessable()->assertJsonPath('message', 'Bulan RAK harus 1 sampai 12.');

        // simpan sebagian rincian boleh; bulan 0 tidak disimpan
        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", ['nilai' => [$this->r1 => $this->bulan([1 => 500000, 2 => '499000.00'])]])->assertOk();
        $this->assertSame([1 => '500000.00', 2 => '499000.00'], RakRincian::where('id_rincian', $this->r1)->orderBy('bulan')->pluck('nilai', 'bulan')->all());
        $this->assertSame(['Narasumber: RAK Rp 0,00, rincian Rp 999.990,00'], app(RakService::class)->masalah(\App\Models\Penganggaran\SubKegBl::find($this->id)));

        // bagi rata ke bulan pelaksanaan (Maret–Mei), menimpa RAK lama
        DB::table('sub_keg_bl')->where('id', $this->id)->update(['waktu_pelaksanaan_start' => 3, 'waktu_pelaksanaan_finish' => 5]);
        $this->kirim('POST', "/penganggaran/rak/{$this->id}/bagi-rata")->assertOk()->assertJsonPath('message', '2 rincian dibagi rata ke bulan pelaksanaan.');
        $this->assertSame([3 => '333000.00', 4 => '333000.00', 5 => '333000.00'], RakRincian::where('id_rincian', $this->r1)->orderBy('bulan')->pluck('nilai', 'bulan')->all());
        $this->assertSame([3 => '333330.00', 4 => '333330.00', 5 => '333330.00'], RakRincian::where('id_rincian', $this->r2)->orderBy('bulan')->pluck('nilai', 'bulan')->all());
        $this->kirim('GET', '/penganggaran/rak/data?draw=1')->assertJsonPath('data.0.total_rak', '1998990.00')->assertJsonPath('data.0.selisih', '0.00');

        // rincian berubah setelah RAK diisi: tampil sebagai selisih; rincian terhapus tidak dihitung
        $this->kirim('DELETE', "/penganggaran/rka-belanja/{$this->id}/rincian/{$this->r2}")->assertOk();
        $this->kirim('GET', '/penganggaran/rak/data?draw=1')->assertJsonPath('data.0.total_rak', '999000.00');

        // rincian dokumen lain ditolak
        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", ['nilai' => [$this->r2 => $this->bulan([1 => 999990])]])
            ->assertUnprocessable()->assertJsonPath('message', 'Rincian tidak ditemukan pada sub kegiatan ini.');
    }

    public function test_gerbang_status_dan_izin(): void
    {
        $isi = ['nilai' => [$this->r1 => $this->bulan([12 => 999000])]];

        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", $isi, $this->tapd)->assertForbidden();
        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", $isi, $this->userUnit('operator-skpd', $this->unitB))->assertNotFound();

        // RAK tetap dapat dilengkapi selama verifikasi
        DB::table('sub_keg_bl')->where('id', $this->id)->update(['status' => 'diajukan']);
        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", $isi)->assertOk();

        DB::table('sub_keg_bl')->where('id', $this->id)->update(['status' => 'ditetapkan']);
        $this->kirim('PUT', "/penganggaran/rak/{$this->id}", $isi)->assertUnprocessable()->assertJsonPath('message', 'RAK dokumen berstatus "ditetapkan" tidak dapat diubah.');

        DB::table('sub_keg_bl')->where('id', $this->id)->update(['status' => 'draft']);
        DB::table('jadwal')->where('id', $this->jadwal)->update(['allow_rak' => false]);
        $this->kirim('POST', "/penganggaran/rak/{$this->id}/bagi-rata")->assertUnprocessable();
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get("/penganggaran/rak/{$this->id}")
            ->assertOk()->assertDontSee('id="rak_simpan"', false);
    }
}
