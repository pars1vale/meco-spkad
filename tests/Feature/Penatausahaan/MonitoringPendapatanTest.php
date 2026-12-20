<?php

namespace Tests\Feature\Penatausahaan;

use Illuminate\Support\Facades\DB;

/** Langkah 12g5: Monitoring Realisasi Pendapatan (per rekening, rekap unit, per tanggal, cakupan) + kartu & tugas dashboard. */
class MonitoringPendapatanTest extends PenatausahaanTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->siapSpd();
        $this->travelTo('2026-03-15 10:00:00');
        $akun = (int) DB::table('akun')->where('kode_akun', '4.1.01.01.01.0001')->value('id');
        $dpaRincian = (int) DB::table('dpa_rincian')->whereNotNull('id_rka_pendapatan')->value('id');

        // TBP 600.000 disetor & diterima 11-03, TBP 200.000 disetor (STS diajukan), TBP 100.000 belum disetor
        foreach ([[600000, 'diterima_bud'], [200000, 'diajukan'], [100000, null]] as $i => [$nilai, $statusSts]) {
            $tbp = DB::table('tbp')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'nomor_tbp' => 'T'.$i, 'tanggal_tbp' => '2026-03-0'.($i + 1),
                'nama_penyetor' => 'P', 'cara_bayar' => 'tunai', 'uraian' => 'Pajak', 'total' => $nilai, 'status' => 'diterbitkan']);
            $tr = DB::table('tbp_rincian')->insertGetId(['id_tbp' => $tbp, 'id_dpa_rincian' => $dpaRincian, 'id_akun' => $akun, 'nilai' => $nilai]);
            if ($statusSts) {
                $sts = DB::table('sts')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'PENDAPATAN', 'nomor_sts' => 'S'.$i,
                    'tanggal_sts' => '2026-03-10', 'id_rkud' => $this->rkud, 'uraian' => 'Setor', 'total' => $nilai, 'status' => $statusSts,
                    'tanggal_terima' => $statusSts === 'diterima_bud' ? '2026-03-11' : null]);
                DB::table('sts_rincian')->insert(['id_sts' => $sts, 'id_tbp' => $tbp, 'id_tbp_rincian' => $tr, 'id_dpa_rincian' => $dpaRincian, 'id_akun' => $akun, 'nilai' => $nilai]);
            }
        }
    }

    public function test_monitoring_dan_dashboard(): void
    {
        $bendahara = $this->userUnit('bendahara-penerimaan', $this->unitA);
        $res = $this->halaman('/monitoring/realisasi-pendapatan', $bendahara)->assertOk()->assertSee('id="mrp_tabel"', false)->assertSee('4.1.01.01.01.0001');
        $this->assertSame('rekening', $res->viewData('kelompok'));
        $t = $res->viewData('total');
        $this->assertSame(['1500000.00', '900000.00', '100000.00', '200000.00', '600000.00', '900000.00', 40.0],
            [$t['anggaran'], $t['tbp'], $t['belum_setor'], $t['proses_setor'], $t['realisasi'], $t['sisa'], $t['capaian']]);
        $this->assertSame('rekening', $this->halaman('/monitoring/realisasi-pendapatan?kelompok=skpd', $bendahara)->viewData('kelompok'));
        $this->assertSame('0.00', $this->halaman('/monitoring/realisasi-pendapatan?per=2026-03-10', $bendahara)->viewData('total')['realisasi']);
        $this->assertCount(0, $this->halaman('/monitoring/realisasi-pendapatan?q=retribusi', $bendahara)->viewData('baris'));
        $this->halaman('/monitoring/realisasi-pendapatan?unit='.$this->unitB, $bendahara)->assertNotFound();
        $this->halaman('/monitoring/realisasi-pendapatan', $this->userUnit('bendahara-pengeluaran', $this->unitA))->assertForbidden();

        // pengguna semua unit: rekap per unit
        $bud = $this->halaman('/monitoring/realisasi-pendapatan', $this->bud)->assertOk();
        $this->assertSame('skpd', $bud->viewData('kelompok'));
        $this->assertSame(['600000.00'], $bud->viewData('baris')->pluck('realisasi')->all());

        // dashboard: kartu pendapatan & tugas penerimaan
        $dash = $this->halaman('/penatausahaan/dashboard', $bendahara)->assertOk()->assertSee('data-kartu="pendapatan_diterima"', false)
            ->assertSee('TBP terbit belum disetor ke RKUD');
        $kartu = collect($dash->viewData('kartu'))->firstWhere('kunci', 'pendapatan_diterima');
        $this->assertSame([1, '600000.00'], [$kartu['jumlah'], $kartu['nilai']]);
        $this->halaman('/penatausahaan/dashboard', $this->userUnit('kuasa-bud', $this->unitB))->assertOk()->assertSee('STS menunggu diterima (Penerimaan Kas)');
        $this->halaman('/penatausahaan/dashboard', $this->userUnit('bendahara-pengeluaran', $this->unitA))->assertOk()
            ->assertDontSee('data-kartu="pendapatan_diterima"', false);
    }
}
