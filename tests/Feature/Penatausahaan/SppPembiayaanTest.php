<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Sistem\Penomoran;
use App\Models\User;
use App\Services\Penatausahaan\RealisasiPembiayaanService;
use App\Services\Penatausahaan\SisaPaguService;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12h3: SPP LS Pembiayaan (rekening 6.2 DPA pembiayaan) → SPM → SP2D; realisasi pengeluaran pembiayaan.
 * Langkah 12h4: SPD SKPKD memuat rekening pengeluaran pembiayaan; SPP LS Pembiayaan dibatasi sisa SPD.
 */
class SppPembiayaanTest extends PenatausahaanTestCase
{
    private User $bendaharaB;

    private User $ppkB;

    private User $paB;

    private User $kuasaBud;

    private array $rek;

    private int $spdB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bendaharaB = $this->userUnit('bendahara-pengeluaran', $this->unitB);
        $this->ppkB = $this->userUnit('ppk-skpd', $this->unitB);
        $this->paB = $this->userUnit('pa-kpa', $this->unitB);
        $this->kuasaBud = $this->userUnit('kuasa-bud', $this->unitB);
        $this->jadikanPejabat($this->kuasaBud, 'KUASA_BUD');
        $this->siapSpd();
        $this->rek = $this->dpaPembiayaan();
        $this->spdB = DB::table('spd')->insertGetId(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_kebijakan_spd' => DB::table('kebijakan_spd')->value('id'),
            'id_unit' => $this->unitB, 'nomor_spd' => '002/SPD/2026', 'nomor_urut' => 2, 'tanggal_dibuat' => '2026-01-02', 'bulan_terbit' => 1, 'jenis_periode' => 'triwulan',
            'urutan_periode' => 1, 'periode_bulan_awal' => 1, 'periode_bulan_akhir' => 3, 'status' => 'diotorisasi_bud', 'tanggal_otorisasi' => '2026-01-05']);
        DB::table('spd_rincian')->insert(['id_spd' => $this->spdB, 'level' => 'pembiayaan', 'id_akun' => $this->akunPenyertaan(), 'nilai' => 18000000]);
        foreach (['spd' => '{URUT}/SPD/{TAHUN}', 'spp' => '{URUT}/SPP/{TAHUN}', 'spm' => '{URUT}/SPM/{TAHUN}', 'sp2d' => '{URUT}/SP2D/{JENIS}/{TAHUN}'] as $jenis => $format) {
            Penomoran::query()->create(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => $jenis, 'cakupan' => 'global', 'format_nomor' => $format,
                'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'ajukan']);
        }
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['id_bank' => $this->bank, 'no_rekening' => '123456', 'nama_rekening' => 'PT BUMD']);
    }

    private function header(array $ubah = []): array
    {
        return array_merge(['id_unit' => $this->unitB, 'jenis' => 'LS_PEMBIAYAAN', 'tanggal_spp' => '2026-02-01', 'id_spd' => $this->spdB,
            'id_pihak_ketiga' => $this->pihak, 'uraian' => 'Penyertaan modal PT BUMD', 'dasar_jenis' => 'Perda Penyertaan Modal',
            'dasar_nomor' => '3 Tahun 2025', 'dasar_tanggal' => '2025-10-01'], $ubah);
    }

    private function akunPenyertaan(): int
    {
        return (int) DB::table('dpa_rincian')->where('id', $this->rek['penyertaan'])->value('id_akun');
    }

    private function posisi(): array
    {
        return app(RealisasiPembiayaanService::class)->rekening(['tahun' => self::TAHUN])[$this->unitB.'-'.DB::table('dpa_rincian')->where('id', $this->rek['penyertaan'])->value('id_akun')];
    }

    public function test_spp_ls_pembiayaan_sampai_sp2d(): void
    {
        $url = '/penatausahaan/spp';

        // header: unit tanpa DPA pembiayaan, dokumen dasar wajib
        $this->kirim('POST', $url, $this->header(['id_unit' => $this->unitA, 'id_spd' => $this->spdSah]), $this->userUnit('bendahara-pengeluaran', $this->unitA))
            ->assertUnprocessable()->assertJsonPath('message', 'Unit ini tidak memiliki DPA pembiayaan dengan rekening pengeluaran (6.2) yang disahkan pada jadwal DPA aktif.');
        $this->kirim('POST', $url, $this->header(['dasar_nomor' => '']), $this->bendaharaB)->assertUnprocessable()
            ->assertJsonPath('message', 'Dokumen dasar (jenis, nomor, tanggal) wajib diisi untuk SPP LS Pembiayaan.');
        $this->kirim('POST', $url, $this->header(['id_pihak_ketiga' => null]), $this->bendaharaB)->assertUnprocessable()
            ->assertJsonPath('message', 'Pihak ketiga wajib diisi untuk SPP LS.');
        $id = $this->kirim('POST', $url, $this->header(), $this->bendaharaB)->assertCreated()->json('id');
        $this->assertDatabaseHas('spp', ['id' => $id, 'jenis' => 'LS_PEMBIAYAAN', 'dasar_nomor' => '3 Tahun 2025', 'id_rekening_skpd' => null]);

        // rincian: hanya rekening 6.2 DPA pembiayaan unit, dibatasi sisa anggaran pembiayaan
        $this->halaman("$url/$id/rincian", $this->bendaharaB)->assertOk()->assertSee('Rincian Pengeluaran Pembiayaan')->assertSee('6.2.02.01.01.0001')
            ->assertSee('id="spp_dasar"', false)->assertDontSee('6.1.01.01.01.0001');
        $this->kirim('PUT', "$url/$id/rincian", ['baris' => [['id_dpa_rincian' => $this->rek['silpa'], 'nilai' => 1000]]], $this->bendaharaB)->assertUnprocessable()
            ->assertJsonPath('message', "Rincian DPA #{$this->rek['silpa']} bukan rekening pengeluaran pembiayaan (6.2) DPA pembiayaan sah unit ini.");
        $this->kirim('PUT', "$url/$id/rincian", ['baris' => [['id_dpa_rincian' => $this->dpaRincian, 'nilai' => 1000]]], $this->bendaharaB)->assertUnprocessable();
        $this->kirim('PUT', "$url/$id/rincian", ['baris' => [['id_dpa_rincian' => $this->rek['penyertaan'], 'nilai' => 20000001]]], $this->bendaharaB)->assertUnprocessable()
            ->assertJsonPath('message', '6.2.02.01.01.0001 Penyertaan Modal BUMD: nilai Rp 20.000.001,00 melebihi sisa anggaran pembiayaan Rp 20.000.000,00.');
        $this->kirim('PUT', "$url/$id/rincian", ['baris' => [['id_dpa_rincian' => $this->rek['penyertaan'], 'nilai' => 18000001]]], $this->bendaharaB)->assertUnprocessable()
            ->assertJsonPath('message', '6.2.02.01.01.0001 Penyertaan Modal BUMD: nilai Rp 18.000.001,00 melebihi sisa SPD Rp 18.000.000,00 (SPD kumulatif Rp 18.000.000,00).');
        $this->kirim('PUT', "$url/$id/rincian", ['baris' => [['id_dpa_rincian' => $this->rek['penyertaan'], 'nilai' => 15000000]]], $this->bendaharaB)->assertOk();
        $this->assertDatabaseHas('spp', ['id' => $id, 'nilai_spp' => 15000000]);
        $this->assertSame(['0.00', '15000000.00', '5000000.00'], [$this->posisi()['realisasi'], $this->posisi()['proses'], $this->posisi()['sisa']]);
        $this->assertSame(['18000000.00', '3000000.00', '3000000.00'], [$this->posisi()['spd'], $this->posisi()['sisa_spd'], $this->posisi()['tersedia']]);

        // SPP kedua tidak boleh melampaui sisa (SPP pertama dihitung proses)
        $lain = $this->kirim('POST', $url, $this->header(), $this->bendaharaB)->assertCreated()->json('id');
        $this->kirim('PUT', "$url/$lain/rincian", ['baris' => [['id_dpa_rincian' => $this->rek['penyertaan'], 'nilai' => 4000000]]], $this->bendaharaB)->assertUnprocessable()
            ->assertJsonPath('message', '6.2.02.01.01.0001 Penyertaan Modal BUMD: nilai Rp 4.000.000,00 melebihi sisa SPD Rp 3.000.000,00 (SPD kumulatif Rp 18.000.000,00).');
        $this->kirim('DELETE', "$url/$lain", user: $this->bendaharaB)->assertOk();

        // belanja tidak terpengaruh
        $this->actingAs($this->bendaharaB);
        $this->assertSame('0.00', app(SisaPaguService::class)->rincian($this->unitA, ['tahun' => self::TAHUN])->first()['outstanding']);

        // alur SPP → SPM → SP2D
        foreach ([['ajukan', $this->bendaharaB], ['verifikasi', $this->ppkB], ['setujui', $this->ppkB]] as [$aksi, $user]) {
            $this->kirim('POST', "$url/$id/aksi/$aksi", [], $user)->assertOk();
        }
        $spm = $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $id, 'tanggal_spm' => '2026-02-03'], $this->ppkB)->assertCreated()->json('id');
        $this->assertDatabaseHas('spm', ['id' => $spm, 'jenis' => 'LS_PEMBIAYAAN']);
        $this->kirim('POST', "/penatausahaan/spm/$spm/aksi/kirim-bud", [], $this->paB)->assertOk();
        $this->kirim('POST', "/penatausahaan/spm/$spm/aksi/terima", [], $this->kuasaBud)->assertOk();
        $sp2d = $this->kirim('POST', '/penatausahaan/sp2d', ['id_spm' => $spm, 'tanggal_sp2d' => '2026-02-05', 'id_rkud' => $this->rkud], $this->kuasaBud)->assertCreated()->json('id');
        $this->assertDatabaseHas('sp2d', ['id' => $sp2d, 'id_pihak_ketiga' => $this->pihak, 'nilai_netto' => 15000000, 'nomor_sp2d' => '001/SP2D/LS_PEMBIAYAAN/2026']);

        $this->assertSame(['15000000.00', '0.00', '5000000.00'], [$this->posisi()['realisasi'], $this->posisi()['proses'], $this->posisi()['sisa']]);
        $this->assertSame('0.00', app(RealisasiPembiayaanService::class)->rekening(['tahun' => self::TAHUN, 'per' => '2026-02-04'])[$this->unitB.'-'.$this->posisi()['id_akun']]['realisasi']);

        // 12h5 monitoring realisasi pembiayaan & dashboard: penerimaan SiLPA disahkan Rp 48,5 jt, pengeluaran Rp 15 jt → netto Rp 33,5 jt
        DB::table('penerimaan_pembiayaan')->insert(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitB, 'id_dpa_rincian' => $this->rek['silpa'],
            'id_akun' => DB::table('dpa_rincian')->where('id', $this->rek['silpa'])->value('id_akun'), 'nomor' => '001/PEMB/2026', 'tanggal' => '2026-03-10',
            'id_rkud' => $this->rkud, 'uraian' => 'SiLPA', 'nilai' => 48500000, 'status' => 'disahkan', 'dasar_jenis' => 'LHP BPK', 'dasar_nomor' => '1', 'dasar_tanggal' => '2026-03-01']);
        $this->halaman('/monitoring/realisasi-pembiayaan', $this->bud)->assertOk()
            ->assertSeeInOrder(['6.1 Penerimaan Pembiayaan', '6.1.01.01.01.0001', 'SiLPA Tahun Sebelumnya', '48.500.000,00', '97,00%',
                '6.2 Pengeluaran Pembiayaan', '6.2.02.01.01.0001', 'Penyertaan Modal BUMD', '18.000.000,00', '15.000.000,00', '75,00%'])
            ->assertSee('id="mpb_netto">33.500.000,00', false)->assertSee('Realisasi Pembiayaan');
        $this->halaman('/monitoring/realisasi-pembiayaan?per=2026-02-04', $this->bud)->assertOk()->assertSee('id="mpb_netto">0,00', false);
        $this->halaman('/monitoring/realisasi-pembiayaan', $this->pa)->assertForbidden();
        $this->halaman('/penatausahaan/dashboard', $this->bud)->assertOk()->assertSee('data-kartu="pembiayaan_netto"', false)
            ->assertSee('Rp 33.500.000,00')->assertSee('penerimaan Rp 48.500.000 − pengeluaran Rp 15.000.000');
        $this->halaman('/penatausahaan/dashboard', $this->bendaharaB)->assertOk()->assertDontSee('data-kartu="pembiayaan_netto"', false);
    }

    public function test_spd_skpkd_memuat_pengeluaran_pembiayaan(): void
    {
        $penyusun = $this->userUnit('penyusun-spd', $this->unitB);
        $this->jadikanPejabat($this->bud, 'BUD');
        $kunci = 'b'.$this->akunPenyertaan();

        // unit B hanya punya DPA pembiayaan: SPD tetap dapat dibuat; rincian hanya rekening 6.2
        $id = $this->kirim('POST', '/spd', ['id_unit' => $this->unitB, 'urutan_periode' => 2, 'bulan_terbit' => 4], $penyusun)->assertCreated()->json('id');
        $this->halaman("/spd/$id/rincian", $penyusun)->assertOk()->assertSee('Pengeluaran Pembiayaan')->assertSee('data-kunci="'.$kunci.'"', false)
            ->assertSee('6.2.02.01.01.0001')->assertDontSee('6.1.01.01.01.0001');

        // batas: akumulasi SPD lain (Rp 18 jt) + SPD ini ≤ anggaran DPA pembiayaan Rp 20 jt
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => [$kunci => 2000000.01]], $penyusun)->assertUnprocessable()
            ->assertJsonPath('message', '6.2.02.01.01.0001 Penyertaan Modal BUMD: SPD kumulatif Rp 20.000.000,01 melebihi anggaran DPA Rp 20.000.000,00.');
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => [$kunci => 2000000]], $penyusun)->assertOk();
        $this->assertDatabaseHas('spd_rincian', ['id_spd' => $id, 'level' => 'pembiayaan', 'id_akun' => $this->akunPenyertaan(), 'id_sub_keg_bl' => null, 'nilai' => 2000000]);
        $this->halaman("/spd/$id/rincian", $penyusun)->assertSee('18.000.000,00');

        // SPD baru menambah sisa SPD SPP LS Pembiayaan setelah diotorisasi
        $this->assertSame('18000000.00', $this->posisi()['spd']);
        DB::table('spd')->whereNotNull('nomor_urut')->update(['nomor_urut' => DB::raw('nomor_urut + 900')]); // fixture DB tidak lewat counter penomoran
        $this->kirim('POST', "/spd/$id/aksi/ajukan", user: $penyusun)->assertOk();
        $this->kirim('POST', "/spd/$id/aksi/otorisasi", user: $this->bud)->assertOk();
        $this->assertSame(['20000000.00', '20000000.00'], [$this->posisi()['spd'], $this->posisi()['tersedia']]);

        // pagu belanja (kebijakan per sub kegiatan) tidak terpengaruh baris pembiayaan
        $this->actingAs($this->bendaharaB);
        $this->assertSame('500000.00', app(SisaPaguService::class)->rincian($this->unitA, ['tahun' => self::TAHUN])->first()['spd']);
    }
}
