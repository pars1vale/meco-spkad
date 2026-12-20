<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Langkah 12g2: TBP — header, rincian per rekening DPA pendapatan, terbitkan (nomor), batal, cakupan unit. */
class TbpTest extends PenatausahaanTestCase
{
    private User $bendahara;

    private int $akunPend;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapSpd();
        $this->travelTo('2026-03-15 10:00:00');
        $this->bendahara = $this->userUnit('bendahara-penerimaan', $this->unitA);
        $this->akunPend = (int) DB::table('akun')->where('kode_akun', '4.1.01.01.01.0001')->value('id');
        DB::table('penomoran')->insert(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => 'tbp', 'cakupan' => 'unit',
            'format_nomor' => '{URUT}/TBP/{TAHUN}', 'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'terbit']);
    }

    private function header(array $ubah = []): array
    {
        return $ubah + ['id_unit' => $this->unitA, 'tanggal_tbp' => '2026-03-10', 'cara_bayar' => 'tunai', 'nama_penyetor' => 'Hotel Sentani', 'uraian' => 'Pajak hotel Februari'];
    }

    public function test_alur_tbp(): void
    {
        $this->halaman('/penatausahaan/tbp', $this->bendahara)->assertOk()->assertSee('id="tbp_info"', false)
            ->assertSee('Penatausahaan Penerimaan')->assertSee('TBP (Tanda Bukti Pembayaran)');
        // header: tanggal masa depan & unit tanpa DPA pendapatan ditolak
        $this->kirim('POST', '/penatausahaan/tbp', $this->header(['tanggal_tbp' => '2026-03-16']), $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal TBP tidak boleh setelah hari ini (uang harus sudah diterima).');
        $this->kirim('POST', '/penatausahaan/tbp', $this->header(['id_unit' => $this->unitB]), $this->userUnit('bendahara-penerimaan', $this->unitB))
            ->assertUnprocessable()->assertJsonPath('message', 'Unit ini tidak memiliki DPA pendapatan yang disahkan pada jadwal DPA aktif.');
        $id = $this->kirim('POST', '/penatausahaan/tbp', $this->header(), $this->bendahara)->assertCreated()->json('id');

        // halaman rincian: rekening DPA pendapatan tersedia, belum bisa diterbitkan
        $this->halaman("/penatausahaan/tbp/$id/rincian", $this->bendahara)->assertOk()->assertSee('4.1.01.01.01.0001')
            ->assertSee('Rincian rekening pendapatan belum diisi.');
        $this->kirim('POST', "/penatausahaan/tbp/$id/aksi/terbitkan", user: $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'TBP belum dapat diterbitkan: Rincian rekening pendapatan belum diisi.');

        // rincian: rekening di luar DPA ditolak, duplikat ditolak; nilai boleh melampaui anggaran
        $lain = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '4.1.02.01.01.0001', 'nama_akun' => 'Retribusi', 'level' => 6, 'jenis_akun' => 'pendapatan']);
        $this->kirim('PUT', "/penatausahaan/tbp/$id/rincian", ['baris' => [['id_akun' => $lain, 'nilai' => 1]]], $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'Rekening pendapatan tidak ada pada DPA pendapatan sah unit ini.');
        $this->kirim('PUT', "/penatausahaan/tbp/$id/rincian", ['baris' => [['id_akun' => $this->akunPend, 'nilai' => 1], ['id_akun' => $this->akunPend, 'nilai' => 2]]], $this->bendahara)
            ->assertUnprocessable();
        $this->kirim('PUT', "/penatausahaan/tbp/$id/rincian", ['baris' => [['id_akun' => $this->akunPend, 'uraian' => 'Februari', 'nilai' => 1600000]]], $this->bendahara)->assertOk();
        $this->assertSame('1600000.00', DB::table('tbp')->where('id', $id)->value('total'));

        // terbitkan: nomor F17; setelah terbit tidak dapat diubah/dihapus
        $this->kirim('POST', "/penatausahaan/tbp/$id/aksi/terbitkan", user: $this->bendahara)->assertOk();
        $this->assertDatabaseHas('tbp', ['id' => $id, 'status' => 'diterbitkan', 'nomor_tbp' => '001/TBP/2026']);
        $this->kirim('PUT', "/penatausahaan/tbp/$id/rincian", ['baris' => [['id_akun' => $this->akunPend, 'nilai' => 1]]], $this->bendahara)->assertUnprocessable();
        $this->kirim('DELETE', "/penatausahaan/tbp/$id", user: $this->bendahara)->assertUnprocessable();

        // posisi pendapatan: TBP terbit & belum disetor, realisasi masih 0 (menunggu STS diterima BUD)
        $r = app(\App\Services\Penatausahaan\RealisasiPendapatanService::class)->rekening($this->unitA, ['tahun' => self::TAHUN])[$this->akunPend];
        $this->assertSame(['1500000.00', '1600000.00', '1600000.00', '0.00'], [$r['anggaran'], $r['tbp'], $r['belum_setor'], $r['realisasi']]);

        // daftar: cakupan unit
        $this->kirim('GET', '/penatausahaan/tbp/data?draw=1&start=0&length=10', user: $this->bendahara)->assertOk()->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.nomor_teks', '001/TBP/2026');
        $this->kirim('GET', '/penatausahaan/tbp/data?draw=1&start=0&length=10', user: $this->userUnit('bendahara-penerimaan', $this->unitB))->assertJsonPath('recordsTotal', 0);
        $this->kirim('GET', '/penatausahaan/tbp/data?draw=1&start=0&length=10', user: $this->userUnit('bendahara-pengeluaran', $this->unitA))->assertForbidden();

        // batal: alasan wajib; TBP yang sudah masuk STS aktif tidak dapat dibatalkan
        $sts = DB::table('sts')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'PENDAPATAN', 'tanggal_sts' => '2026-03-11',
            'id_rkud' => $this->rkud, 'uraian' => 'Setor', 'total' => 1600000, 'status' => 'draft']);
        DB::table('sts_rincian')->insert(['id_sts' => $sts, 'id_tbp' => $id, 'id_akun' => $this->akunPend, 'nilai' => 1600000]);
        $this->kirim('POST', "/penatausahaan/tbp/$id/aksi/batal", ['alasan' => 'Salah input'], $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'TBP sudah masuk STS; batalkan atau keluarkan dari STS-nya terlebih dahulu.');
        DB::table('sts')->where('id', $sts)->update(['status' => 'dibatalkan']);
        $this->kirim('POST', "/penatausahaan/tbp/$id/aksi/batal", [], $this->bendahara)->assertUnprocessable();
        $this->kirim('POST', "/penatausahaan/tbp/$id/aksi/batal", ['alasan' => 'Salah input'], $this->bendahara)->assertOk();
        $this->assertDatabaseHas('tbp', ['id' => $id, 'status' => 'dibatalkan', 'alasan_batal' => 'Salah input']);
        $this->halaman("/penatausahaan/tbp/$id/rincian", $this->bendahara)->assertOk()->assertSee('Alasan batal: Salah input');
    }
}
