<?php

namespace Tests\Feature\Penatausahaan;

use Illuminate\Support\Facades\DB;

/** Langkah 13c: Monitoring Sisa Pagu (F15) — pengelompokan, total & serapan, posisi SPD, per tanggal, rekap SKPD, cakupan unit. */
class MonitoringSisaPaguTest extends PenatausahaanTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->siapSpd();
        $akun = (int) DB::table('dpa_rincian')->where('id', $this->dpaRincian)->value('id_akun');
        $akar = (int) DB::table('dpa_rincian')->where('id', $this->dpaRincian)->value('id_rincian_asal');

        // SPP LS 200.000 ber-SP2D 10-02 (realisasi LS); SPP LS draft 30.000 (outstanding); SPJ disahkan 01-03 50.000 (realisasi SPJ)
        foreach ([[200000, 'disetujui'], [30000, 'draft']] as [$nilai, $status]) {
            $spp = DB::table('spp')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'LS_BARJAS', 'tanggal_spp' => '2026-02-01',
                'uraian' => 'LS', 'nilai_spp' => $nilai, 'status' => $status, 'id_pihak_ketiga' => $this->pihak]);
            DB::table('spp_rincian')->insert(['id_spp' => $spp, 'id_dpa_rincian' => $this->dpaRincian, 'id_akun' => $akun, 'id_rincian_akar' => $akar, 'nilai' => $nilai]);
            if ($status === 'disetujui') {
                $spm = DB::table('spm')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_spp' => $spp, 'jenis' => 'LS_BARJAS',
                    'tanggal_spm' => '2026-02-05', 'nilai_spm' => $nilai, 'nilai_bersih' => $nilai, 'status' => 'diterima_bud']);
                DB::table('sp2d')->insert(['tahun_anggaran' => self::TAHUN, 'id_spm' => $spm, 'id_unit_bud' => $this->unitB, 'id_rkud' => $this->rkud,
                    'id_pihak_ketiga' => $this->pihak, 'tanggal_sp2d' => '2026-02-10', 'nilai_brutto' => $nilai, 'nilai_netto' => $nilai, 'status' => 'dicairkan']);
            }
        }
        $spj = DB::table('spj')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'UP_GU', 'periode_awal' => '2026-02-01',
            'periode_akhir' => '2026-02-28', 'total_spj' => 50000, 'status' => 'disahkan_ppk', 'tanggal_pengesahan' => '2026-03-01']);
        DB::table('spj_rincian')->insert(['id_spj' => $spj, 'id_dpa_rincian' => $this->dpaRincian, 'id_akun' => $akun, 'id_rincian_akar' => $akar,
            'tanggal_bukti' => '2026-02-15', 'nomor_bukti' => 'B1', 'uraian' => 'Konsumsi', 'nilai' => 50000]);
    }

    public function test_pengelompokan_total_spd_dan_per_tanggal(): void
    {
        $ppk = $this->userUnit('ppk-skpd', $this->unitA);
        $res = $this->halaman('/monitoring/sisa-pagu', $ppk)->assertOk()->assertSee('id="msp_tabel"', false)->assertSee('id="msp_spd"', false);
        $this->assertSame('sub_kegiatan', $res->viewData('kelompok'));
        $this->assertSame($this->unitA, $res->viewData('unitPilih')->id);       // bawaan: SKPD user
        $t = $res->viewData('total');
        $this->assertSame(['999000.00', '200000.00', '50000.00', '250000.00', '30000.00', '719000.00', 25.03],
            [$t['pagu'], $t['realisasi_ls'], $t['realisasi_spj'], $t['realisasi'], $t['outstanding'], $t['sisa'], $t['serapan']]);
        $this->assertSame(['spd' => '500000.00', 'terpakai' => '280000.00', 'sisa_spd' => '220000.00'], $res->viewData('spd'));
        $this->assertCount(1, $res->viewData('baris'));

        foreach (['rekening', 'sumber_dana', 'rincian'] as $k) {
            $r = $this->halaman("/monitoring/sisa-pagu?kelompok=$k", $ppk)->assertOk();
            $this->assertSame('719000.00', $r->viewData('baris')->first()['sisa'], $k);
        }
        $this->assertSame('220000.00', $this->halaman('/monitoring/sisa-pagu?kelompok=rincian', $ppk)->viewData('baris')->first()['tersedia']);
        $this->assertSame('0', (string) $this->halaman('/monitoring/sisa-pagu?q=tidakada', $ppk)->viewData('baris')->count());

        // posisi per tanggal: 15-02 → SP2D sudah, SPJ belum disahkan (outstanding)
        $t = $this->halaman('/monitoring/sisa-pagu?per=2026-02-15', $ppk)->viewData('total');
        $this->assertSame(['200000.00', '0.00', '80000.00'], [$t['realisasi_ls'], $t['realisasi_spj'], $t['outstanding']]);

        // cakupan unit: unit lain ditolak; kelompok SKPD hanya untuk pengguna semua unit
        $this->halaman('/monitoring/sisa-pagu?unit='.$this->unitB, $ppk)->assertNotFound();
        $this->assertSame('sub_kegiatan', $this->halaman('/monitoring/sisa-pagu?kelompok=skpd', $ppk)->assertOk()->viewData('kelompok'));
        $this->halaman('/monitoring/sisa-pagu', $this->userUnit('bendahara-pengeluaran', $this->unitB))->assertOk()->assertSee('Tidak ada rincian DPA');
    }

    public function test_rekap_skpd_untuk_pengguna_pemda(): void
    {
        $res = $this->halaman('/monitoring/sisa-pagu', $this->bud)->assertOk();
        $this->assertSame('skpd', $res->viewData('kelompok'));
        $baris = $res->viewData('baris');
        $this->assertCount(1, $baris);                                            // hanya SKPD yang punya DPA sah
        $this->assertSame(['999000.00', '250000.00', '500000.00', '220000.00'], [$baris[0]['pagu'], $baris[0]['realisasi'], $baris[0]['spd'], $baris[0]['sisa_spd']]);
        $this->assertSame(['spd' => '500000.00', 'terpakai' => '280000.00', 'sisa_spd' => '220000.00'], $res->viewData('spd'));
        $this->assertSame($this->unitA, $this->halaman('/monitoring/sisa-pagu?unit='.$this->unitA, $this->bud)->viewData('unitPilih')->id);
        $this->halaman('/monitoring/sisa-pagu', $this->userUnit('tapd', $this->unitB))->assertOk();
    }
}
