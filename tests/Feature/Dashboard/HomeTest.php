<?php

namespace Tests\Feature\Dashboard;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Penganggaran\PenganggaranTestCase;

/** Dashboard sementara membaca tabel baru (bukan data_unit / data_rka). */
class HomeTest extends PenganggaranTestCase
{
    public function test_dashboard_tampil_dari_tabel_baru(): void
    {
        $this->siapkanRka();
        DB::table('unit')->insert(['tahun_anggaran' => self::TAHUN, 'kode_unit' => '1.01.0.00.0.00.01.0001', 'nama_unit' => 'UPTD', 'id_induk' => $this->unitA]);
        $hibah = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '5.1.05.05.01.0001', 'nama_akun' => 'Hibah', 'level' => 6, 'jenis_akun' => 'belanja']);
        DB::table('standar_harga_rek_belanja')->insert(['id_standar_harga' => $this->ssh, 'id_akun' => $hibah]);
        $id = $this->dokumen('1000000', ['DAU' => '1000000']);
        $kel = $this->kelompok($id, 'subtitle', 'Hibah');
        $this->kirim('POST', "/penganggaran/rka-belanja/$id/rincian", $this->dataRincian($id, $kel, ['id_akun' => $hibah, 'ppn_persen' => 0]))->assertCreated();

        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/home')->assertOk()
            ->assertViewHas('totalSkpd', 2)->assertViewHas('totalUnitSkpd', 1)->assertViewHas('totalRekBelanja', 3)
            ->assertViewHas('totalBelanjaHibah', 900000.0)->assertViewHas('totalBelanjaBansos', 0.0);
    }
}
