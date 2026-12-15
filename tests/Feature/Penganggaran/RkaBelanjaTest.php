<?php

namespace Tests\Feature\Penganggaran;

use App\Models\Penganggaran\RkaRincian;
use App\Models\Penganggaran\SubKegBl;
use App\Services\Penganggaran\RkaBelanjaService;
use Illuminate\Support\Facades\DB;

/** Langkah 8b: RKA belanja (kelompok, rincian dari standar harga, hitung server, batas pagu, salin antarjadwal). */
class RkaBelanjaTest extends PenganggaranTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRka();
    }

    public function test_hitung_volume_total_dan_pembulatan(): void
    {
        $this->assertSame(['6.0000', '999000.00'], RkaBelanjaService::hitung([2, 3], '150000.00', '11.00'));
        $this->assertSame(['1.5000', '50.02'], RkaBelanjaService::hitung(['1.5'], '30.00', '11.15')); // 45 × 1,1115 = 50,0175
    }

    public function test_halaman_dan_pilihan_komponen(): void
    {
        $id = $this->dokumen();
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/penganggaran/rka-belanja')->assertOk()->assertSee('RKA Belanja')->assertDontSee('md_tambah');
        $this->kirim('GET', '/penganggaran/rka-belanja/data?draw=1')->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.sisa', '100000000.00')
            ->assertJsonPath('data.0._aksi.rincian', route('penganggaran.rka-belanja.rincian', $id));
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get("/penganggaran/rka-belanja/$id")->assertOk()->assertSee('Belum ada rincian');

        // hanya komponen aktif yang punya akun belanja level 6; akun level 5 tidak ditawarkan
        $this->kirim('GET', "/penganggaran/rka-belanja/$id/komponen?q=")->assertOk()
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $this->ssh)
            ->assertJsonCount(1, 'results.0.akun')->assertJsonPath('results.0.akun.0.id', $this->akun);
    }

    public function test_kelompok_rincian_dan_batas_pagu(): void
    {
        $id = $this->dokumen('1000000');
        $sub = $this->kelompok($id, 'subtitle', 'Rapat Koordinasi');
        $paket = $this->kelompok($id, 'paket', 'Honor Narasumber', $sub);

        $this->kirim('POST', "/penganggaran/rka-belanja/$id/kelompok", ['tipe' => 'paket', 'uraian' => 'X', 'id_induk' => $paket])
            ->assertUnprocessable()->assertJsonPath('message', 'Paket harus berada di bawah salah satu subtitle sub kegiatan ini.');
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $sub))
            ->assertUnprocessable()->assertJsonPath('message', 'Subtitle "Rapat Koordinasi" memiliki paket; pilih paketnya sebagai kelompok rincian.');
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $paket, ['id_akun' => $this->akunLain]))
            ->assertUnprocessable()->assertJsonPath('message', 'Akun belanja tidak dipetakan ke komponen "Narasumber" atau tidak aktif.');
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $paket, ['koefisien' => array_fill(0, 5, ['volume' => 1, 'id_satuan' => $this->satuan['OH']])]))
            ->assertUnprocessable()->assertJsonValidationErrors('koefisien');

        $idR = $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $paket))->assertCreated()
            ->assertJsonPath('message', 'Rincian disimpan: Rp 999.000,00.')->json('id');
        $r = RkaRincian::find($idR);
        $this->assertSame(['6.0000', '150000.00', '999000.00', $idR, 'Narasumber', 'Spek Narasumber', $this->satuan['OH']],
            [$r->volume_total, $r->harga_satuan, $r->total_harga, $r->id_rincian_akar, $r->nama_komponen, $r->spesifikasi_komponen, $r->id_satuan]);
        $this->assertSame(2, $r->koefisien()->count());
        $this->assertSame('999000.00', SubKegBl::find($id)->pagu_rincian);

        // melebihi pagu: ditolak & cache tidak berubah
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $paket, ['ppn_persen' => 0, 'koefisien' => [['volume' => 1, 'id_satuan' => $this->satuan['OH']]]]))
            ->assertUnprocessable()->assertJsonPath('message', 'Total rincian (Rp 1.149.000,00) melebihi pagu indikatif (Rp 1.000.000,00).');
        $this->assertSame(1, RkaRincian::count());
        $this->assertSame('999000.00', SubKegBl::find($id)->pagu_rincian);

        // harga snapshot tidak ikut berubah saat standar harga diubah
        DB::table('standar_harga')->where('id', $this->ssh)->update(['harga' => 200000]);
        $this->kirim('PUT', "/penganggaran/rka-belanja/$id/rincian/$idR", $this->dataRincian($id, $paket, ['ppn_persen' => 0, 'koefisien' => [['volume' => 4, 'id_satuan' => $this->satuan['OH']]]]))->assertOk();
        $this->assertSame(['150000.00', '600000.00'], [$r->fresh()->harga_satuan, $r->fresh()->total_harga]);
        $this->assertSame(1, $r->koefisien()->count());

        // pagu indikatif tidak boleh diturunkan di bawah rincian
        $this->kirim('PUT', "/penganggaran/renja/$id/pagu", ['pagu_indikatif' => 500000], $this->tapd)
            ->assertUnprocessable()->assertJsonPath('message', 'Pagu indikatif tidak boleh di bawah total rincian belanja (Rp 600.000,00).');

        $this->kirim('DELETE', "/penganggaran/rka-belanja/$id/kelompok/$paket")
            ->assertUnprocessable()->assertJsonPath('message', '"Honor Narasumber" masih memiliki rincian; hapus atau pindahkan rinciannya terlebih dahulu.');
        $this->kirim('DELETE', "/penganggaran/rka-belanja/$id/kelompok/$sub")
            ->assertUnprocessable()->assertJsonPath('message', 'Subtitle "Rapat Koordinasi" masih memiliki paket; hapus paketnya terlebih dahulu.');
        $this->kirim('DELETE', "/penganggaran/rka-belanja/$id/rincian/$idR")->assertOk();
        $this->assertSame('0.00', SubKegBl::find($id)->pagu_rincian);
        $this->kirim('DELETE', "/penganggaran/rka-belanja/$id/kelompok/$paket")->assertOk();

        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get("/penganggaran/rka-belanja/$id")->assertOk()->assertSee('Rapat Koordinasi');
    }

    public function test_gerbang_status_dan_cakupan(): void
    {
        $id = $this->dokumen();
        $sub = $this->kelompok($id, 'subtitle', 'Belanja');

        // sumber dana dokumen lain ditolak
        $lain = $this->buat('0002');
        $this->aturDana($lain, ['DAK' => 5]);
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $sub, ['id_sumberdana_subkeg' => $this->idDana($lain, 'DAK')]))
            ->assertUnprocessable()->assertJsonPath('message', 'Sumber dana harus salah satu sumber dana sub kegiatan ini.');

        $luar = $this->userUnit('operator-skpd', $this->unitB);
        $this->kirim('GET', "/penganggaran/rka-belanja/$id", user: $luar)->assertNotFound();
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $sub), $luar)->assertNotFound();
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/kelompok", ['tipe' => 'subtitle', 'uraian' => 'X'], $this->tapd)->assertForbidden();

        DB::table('jadwal')->where('id', $this->jadwal)->update(['allow_rincian_belanja' => false]);
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $sub))
            ->assertUnprocessable()->assertJsonPath('message', 'Input pada jadwal "Renja 2026" tidak sedang dibuka untuk unit ini (jadwal tidak aktif, di luar waktu, atau tahap ini tidak diizinkan).');
    }

    public function test_ajukan_mensyaratkan_sumber_dana_sama_dengan_rincian(): void
    {
        $id = $this->dokumen('5000000', ['DAU' => '5000000']);
        $sub = $this->kelompok($id, 'subtitle', 'Belanja');
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $sub))->assertCreated();

        // pagu acuan menjadi pagu rincian (999.000)
        $this->kirim('POST', "/penganggaran/renja/$id/ajukan", user: $this->pa)->assertUnprocessable()
            ->assertJsonPath('message', 'Belum dapat diajukan: total sumber dana (Rp 5.000.000,00) harus sama dengan pagu (Rp 999.000,00).');

        $this->aturDana($id, ['DAU' => '500000', 'DAK' => '499000']);
        $this->kirim('POST', "/penganggaran/renja/$id/ajukan", user: $this->pa)->assertUnprocessable()
            ->assertJsonPath('message', 'Belum dapat diajukan: sumber dana DAU (Rp 500.000,00) tidak sama dengan total rincian yang memakainya (Rp 999.000,00); sumber dana DAK (Rp 499.000,00) tidak sama dengan total rincian yang memakainya (Rp 0,00).');

        // sumber dana yang dipakai rincian tidak dapat dihapus
        $this->kirim('PUT', "/penganggaran/renja/$id/sumber-dana", ['baris' => [['id_sumber_dana' => $this->dana['DAK'], 'nominal' => 999000]]])
            ->assertUnprocessable()->assertJsonPath('message', 'Sumber dana "DAU" masih dipakai rincian belanja dan tidak dapat dihapus.');

        $this->aturDana($id, ['DAU' => '999000']);
        $this->kirim('POST', "/penganggaran/renja/$id/ajukan", user: $this->pa)->assertOk();
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/kelompok", ['tipe' => 'subtitle', 'uraian' => 'Lagi'])
            ->assertUnprocessable()->assertJsonPath('message', 'Dokumen berstatus "diajukan" tidak dapat diubah.');
        $this->kirim('GET', '/penganggaran/rka-belanja/data?draw=1')->assertJsonPath('data.0.status_teks', 'Diajukan');
    }

    public function test_salin_membawa_rincian_dan_garis_versi(): void
    {
        $id = $this->dokumen('5000000', ['DAU' => '999000']);
        $sub = $this->kelompok($id, 'subtitle', 'Rapat');
        $paket = $this->kelompok($id, 'paket', 'Honor', $sub);
        $idR = $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $paket))->json('id');

        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'dikunci']);
        $murni = $this->buatJadwal('Murni 2026', 'MURNI', 'aktif', $this->jadwal);
        $this->kirim('POST', '/penganggaran/renja/salin')->assertOk();

        $baru = SubKegBl::where('id_jadwal', $murni)->firstOrFail();
        $r = RkaRincian::whereIn('id_kelompok', $baru->kelompok()->select('id'))->with('kelompok.induk', 'koefisien')->firstOrFail();
        $this->assertSame([$idR, $idR, 'Honor', 'Rapat', '999000.00', 2], [$r->id_rincian_asal, $r->id_rincian_akar, $r->kelompok->uraian, $r->kelompok->induk->uraian, $r->total_harga, $r->koefisien->count()]);
        $this->assertSame($this->idDana($baru->id), $r->id_sumberdana_subkeg);
        $this->assertSame('999000.00', $baru->pagu_rincian);
        $this->assertSame(1, RkaRincian::where('id', '!=', $idR)->count());
    }
}
