<?php

namespace Tests\Feature\Dashboard;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Penganggaran\PenganggaranTestCase;

/** Langkah 13b: Dashboard Anggaran — APBD jadwal acuan, label tematik, belanja khusus, progres status, pagu per SKPD, cakupan unit. */
class HomeTest extends PenganggaranTestCase
{
    public function test_dashboard_anggaran(): void
    {
        $this->siapkanRka();
        DB::table('unit')->insert(['tahun_anggaran' => self::TAHUN, 'kode_unit' => '1.01.0.00.0.00.01.0001', 'nama_unit' => 'UPTD', 'id_induk' => $this->unitA]);
        $hibah = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '5.1.05.05.01.0001', 'nama_akun' => 'Hibah', 'level' => 6, 'jenis_akun' => 'belanja']);
        DB::table('standar_harga_rek_belanja')->insert(['id_standar_harga' => $this->ssh, 'id_akun' => $hibah]);
        $id = $this->dokumen('1000000', ['DAU' => '1000000']);
        $kel = $this->kelompok($id, 'subtitle', 'Hibah');
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $kel, ['id_akun' => $hibah, 'ppn_persen' => 0]))->assertCreated();
        DB::table('sub_keg_bl')->where('id', $id)->update(['status' => 'diajukan']);

        // pendapatan & pembiayaan unit A; label SPM pada sub kegiatan dokumen
        $pend = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '4.1.01.01.01.0001', 'nama_akun' => 'Pajak', 'level' => 6, 'jenis_akun' => 'pendapatan']);
        DB::table('rka_pendapatan')->insert(['id_jadwal' => $this->jadwal, 'id_unit' => $this->unitA, 'id_akun' => $pend, 'uraian' => 'Pajak', 'nilai' => 2000000, 'status' => 'draft']);
        foreach (['6.1.01.01.01.0001' => 500000, '6.2.02.01.01.0001' => 200000] as $kode => $nilai) {
            $akun = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => $kode, 'nama_akun' => 'Pembiayaan', 'level' => 6, 'jenis_akun' => 'pembiayaan']);
            DB::table('rka_pembiayaan')->insert(['id_jadwal' => $this->jadwal, 'id_unit' => $this->unitA, 'id_akun' => $akun, 'uraian' => 'P', 'nilai' => $nilai, 'status' => 'draft']);
        }
        $spm = DB::table('spm_label')->insertGetId(['abjad_spm' => 'A', 'spm_teks' => 'Pendidikan', 'kode_layanan' => '1', 'layanan_teks' => 'PAUD', 'tahun_anggaran' => self::TAHUN]);
        DB::table('mapping_spm_subkegiatan')->insert(['id_spm_label' => $spm, 'id_sub_kegiatan' => DB::table('sub_keg_bl')->where('id', $id)->value('id_sub_kegiatan'),
            'tahun_anggaran' => self::TAHUN]);

        $res = $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/home')->assertOk()
            ->assertSee('id="da_apbd"', false)->assertSee('id="da_progres"', false)->assertSee('Dinas Pendidikan');
        $this->assertSame($this->jadwal, $res->viewData('jadwal')->id);
        $this->assertSame(['pendapatan' => '2000000.00', 'belanja' => '900000.00', 'surplus' => '1100000.00', 'penerimaan' => '500000.00',
            'pengeluaran' => '200000.00', 'netto' => '300000.00', 'silpa' => '1400000.00'], $res->viewData('apbd'));
        $this->assertSame(['spm' => '900000.00', 'kemiskinan' => '0.00'], $res->viewData('tematik'));
        $this->assertSame(['hibah' => '900000.00', 'bansos' => '0.00', 'bankeu' => '0.00'], $res->viewData('khusus'));
        $this->assertSame(['skpd' => 1, 'sub_unit' => 1], $res->viewData('unit'));   // operator unit A: SKPD-nya + sub unit
        $this->assertSame(['diajukan' => 1], $res->viewData('progres')['per_jenis']['sub_keg_bl']);
        $this->assertSame(1, $res->viewData('progres')['menunggu']);
        $skpd = $res->viewData('perSkpd')->first();
        $this->assertSame(['1000000.00', '900000.00', '100000.00', 90.0], [$skpd['pagu_indikatif'], $skpd['rincian'], $skpd['selisih'], $skpd['persen']]);
        $this->assertSame(3, $res->viewData('jenisRekening')['Belanja']);

        // unit lain tidak melihat anggaran unit A
        $lain = $this->userUnit('operator-skpd', $this->unitB);
        $res = $this->actingAs($lain)->withSession(['tahun_anggaran' => self::TAHUN])->get('/home')->assertOk();
        $this->assertSame('0.00', $res->viewData('apbd')['belanja']);
        $this->assertSame('0.00', $res->viewData('apbd')['pendapatan']);
        $this->assertTrue($res->viewData('perSkpd')->isEmpty());
    }

    public function test_tanpa_jadwal(): void
    {
        DB::table('jadwal')->delete();
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/home')->assertOk()->assertSee('id="da_kosong"', false);
    }
}
