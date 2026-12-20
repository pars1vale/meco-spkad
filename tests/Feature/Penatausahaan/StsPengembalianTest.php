<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\User;
use App\Services\Penatausahaan\SisaPaguService;
use App\Services\Penatausahaan\SpjService;
use Illuminate\Support\Facades\DB;

/** Langkah 12g4: STS pengembalian — sisa UP (mengurangi kas bendahara) & contra pos (mengurangi realisasi setelah diterima BUD). */
class StsPengembalianTest extends PenatausahaanTestCase
{
    private User $bendahara;

    private User $kuasaBud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapSpd();
        $this->travelTo('2026-03-15 10:00:00');
        $this->bendahara = $this->userUnit('bendahara-pengeluaran', $this->unitA);
        $this->kuasaBud = $this->userUnit('kuasa-bud', $this->unitB);
        DB::table('penomoran')->insert(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => 'sts', 'cakupan' => 'unit', 'format_nomor' => '{URUT}/STS/{TAHUN}',
            'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'ajukan']);
        $rek = DB::table('rekening_skpd')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_bank' => $this->bank, 'no_rekening' => '777',
            'nama_rekening' => 'Bendahara Disdik']);

        // kas UP: SP2D UP 500.000; SPJ UP/GU disahkan 150.000 pada rincian DPA (realisasi belanja)
        $spp = DB::table('spp')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'UP', 'tanggal_spp' => '2026-01-10',
            'uraian' => 'UP', 'nilai_spp' => 500000, 'status' => 'disetujui', 'id_rekening_skpd' => $rek]);
        $spm = DB::table('spm')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_spp' => $spp, 'jenis' => 'UP',
            'tanggal_spm' => '2026-01-11', 'nilai_spm' => 500000, 'nilai_bersih' => 500000, 'status' => 'diterima_bud']);
        DB::table('sp2d')->insert(['tahun_anggaran' => self::TAHUN, 'id_spm' => $spm, 'id_unit_bud' => $this->unitB, 'id_rkud' => $this->rkud,
            'id_rekening_skpd' => $rek, 'tanggal_sp2d' => '2026-01-12', 'nilai_brutto' => 500000, 'nilai_netto' => 500000, 'status' => 'dicairkan']);
        $r = DB::table('dpa_rincian')->where('id', $this->dpaRincian)->first();
        $spj = DB::table('spj')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'UP_GU', 'periode_awal' => '2026-02-01',
            'periode_akhir' => '2026-02-28', 'total_spj' => 150000, 'status' => 'disahkan_ppk', 'tanggal_pengesahan' => '2026-03-01']);
        DB::table('spj_rincian')->insert(['id_spj' => $spj, 'id_dpa_rincian' => $r->id, 'id_akun' => $r->id_akun, 'id_rincian_akar' => $r->id_rincian_asal,
            'tanggal_bukti' => '2026-02-10', 'nomor_bukti' => 'B1', 'uraian' => 'Konsumsi', 'nilai' => 150000]);
    }

    private function buatSts(string $jenis): int
    {
        return $this->kirim('POST', '/penatausahaan/sts-pengembalian', ['id_unit' => $this->unitA, 'jenis' => $jenis, 'tanggal_sts' => '2026-03-14',
            'id_rkud' => $this->rkud, 'uraian' => 'Pengembalian'], $this->bendahara)->assertCreated()->json('id');
    }

    public function test_setoran_sisa_up_mengurangi_kas_bendahara(): void
    {
        $this->halaman('/penatausahaan/sts-pengembalian', $this->bendahara)->assertOk()->assertSee('STS Pengembalian');
        // jenis pendapatan tidak tersedia di menu pengembalian; bendahara penerimaan tidak berhak
        $this->kirim('POST', '/penatausahaan/sts-pengembalian', ['id_unit' => $this->unitA, 'jenis' => 'PENDAPATAN', 'tanggal_sts' => '2026-03-14',
            'id_rkud' => $this->rkud, 'uraian' => 'x'], $this->bendahara)->assertUnprocessable();
        $this->kirim('GET', '/penatausahaan/sts-pengembalian/data?draw=1&start=0&length=10', user: $this->userUnit('bendahara-penerimaan', $this->unitA))->assertForbidden();

        $id = $this->buatSts('SISA_UP');
        $this->halaman("/penatausahaan/sts/$id/rincian", $this->bendahara)->assertOk()->assertSee('id="sts_kas"', false)->assertSee('350.000,00');
        $this->kirim('PUT', "/penatausahaan/sts/$id/pengembalian", ['baris' => [['nilai' => 400000]]], $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'Setoran Rp 400.000,00 melebihi kas UP bendahara yang tersedia Rp 350.000,00 (SP2D 500.000,00 − SPJ 150.000,00 − setoran sisa lain 0,00).');
        $this->kirim('PUT', "/penatausahaan/sts/$id/pengembalian", ['baris' => [['nilai' => 1], ['nilai' => 2]]], $this->bendahara)->assertUnprocessable();
        $this->kirim('PUT', "/penatausahaan/sts/$id/pengembalian", ['baris' => [['nilai' => 300000]]], $this->bendahara)->assertOk();
        $this->assertDatabaseHas('sts_rincian', ['id_sts' => $id, 'uraian' => 'Pengembalian sisa UP', 'nilai' => 300000]);

        // kas bendahara untuk SPJ ikut berkurang sejak STS dibuat
        $kas = app(SpjService::class)->kas($this->unitA, self::TAHUN, 'UP_GU');
        $this->assertSame(['300000.00', '50000.00'], [$kas['disetor'], $kas['tersedia']]);

        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/ajukan", user: $this->bendahara)->assertOk();
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/terima", ['tanggal_terima' => '2026-03-15', 'no_ref_bank' => 'NK-9'], $this->kuasaBud)->assertOk();
        $this->assertDatabaseHas('sts', ['id' => $id, 'status' => 'diterima_bud', 'nomor_sts' => '001/STS/2026']);
        $this->kirim('GET', '/penatausahaan/sts/penerimaan/data?draw=1&start=0&length=10&filter[status]=diterima_bud', user: $this->kuasaBud)->assertJsonPath('recordsTotal', 1);
    }

    public function test_contra_pos_mengurangi_realisasi_setelah_diterima(): void
    {
        $id = $this->buatSts('CONTRA_POS');
        $this->halaman("/penatausahaan/sts/$id/rincian", $this->bendahara)->assertOk()->assertSee('id="sts_contra"', false);
        $this->kirim('PUT', "/penatausahaan/sts/$id/pengembalian", ['baris' => [['id_dpa_rincian' => $this->dpaRincian, 'nilai' => 200000]]], $this->bendahara)
            ->assertUnprocessable()->assertJsonFragment(['message' => DB::table('akun')->where('id', DB::table('dpa_rincian')->where('id', $this->dpaRincian)->value('id_akun'))->value('kode_akun')
                .' '.DB::table('dpa_rincian')->where('id', $this->dpaRincian)->value('uraian').': pengembalian Rp 200.000,00 melebihi realisasi yang dapat dikembalikan Rp 150.000,00.']);
        $this->kirim('PUT', "/penatausahaan/sts/$id/pengembalian", ['baris' => [['id_dpa_rincian' => $this->dpaRincian, 'nilai' => 100000]]], $this->bendahara)->assertOk();

        // contra pos lain dibatasi sisa 50.000
        $lain = $this->buatSts('CONTRA_POS');
        $this->kirim('PUT', "/penatausahaan/sts/$lain/pengembalian", ['baris' => [['id_dpa_rincian' => $this->dpaRincian, 'nilai' => 60000]]], $this->bendahara)->assertUnprocessable();

        $posisi = fn () => app(SisaPaguService::class)->rincian($this->unitA, ['tahun' => self::TAHUN])[$this->dpaRincian];
        $this->assertSame(['150000.00', '0.00'], [$posisi()['realisasi'], $posisi()['contra_pos']]);   // belum diterima BUD
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/ajukan", user: $this->bendahara)->assertOk();
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/terima", ['tanggal_terima' => '2026-03-15', 'no_ref_bank' => 'NK-10'], $this->kuasaBud)->assertOk();
        $p = $posisi();
        $this->assertSame(['50000.00', '100000.00', '949000.00'], [$p['realisasi'], $p['contra_pos'], $p['sisa']]);

        // monitoring sisa pagu ikut neto
        $t = $this->halaman('/monitoring/sisa-pagu', $this->userUnit('ppk-skpd', $this->unitA))->assertOk()->viewData('total');
        $this->assertSame(['50000.00', '100000.00'], [$t['realisasi'], $t['contra_pos']]);
    }
}
