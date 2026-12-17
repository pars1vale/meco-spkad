<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Spd\KebijakanSpd;
use App\Models\Spd\PenerbitanSpd;
use App\Models\Spd\PeriodeSpd;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Dpa\DpaTestCase;

/**
 * Fixture bersama langkah 12: satu rincian DPA unit A (sub kegiatan 0001, pagu Rp 999.000), pihak ketiga, bank & RKUD.
 * siapSpd(): DPA aktif + kebijakan Triwulan/Per Sub Kegiatan + SPD sah Rp 500.000 (dan SPD draft Rp 100.000 yang tidak dihitung).
 */
abstract class PenatausahaanTestCase extends DpaTestCase
{
    protected int $dpaRincian;

    protected int $spdSah;

    protected int $spdDraft;

    protected int $pihak;

    protected int $bank;

    protected int $rkud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pihak = DB::table('pihak_ketiga')->insertGetId(['jenis' => 'rekanan', 'nama' => 'CV Maju', 'active' => true]);
        $this->bank = DB::table('bank')->insertGetId(['kode_bank' => '002', 'nama_bank' => 'Bank Papua']);
        $jenis = DB::table('jenis_rkud')->insertGetId(['kode_jenis_rkud' => 'UTAMA', 'nama_jenis_rkud' => 'RKUD Utama']);
        $this->rkud = DB::table('rkud')->insertGetId(['id_jenis_rkud' => $jenis, 'id_bank' => $this->bank, 'nama_rekening' => 'Kas Daerah', 'nomor_rekening' => '1']);
    }

    protected function siapSpd(): void
    {
        $this->dpaAktif();
        $this->dpaRincian = (int) DB::table('dpa_rincian')->whereNotNull('id_rincian_asal')->value('id');
        $k = KebijakanSpd::query()->create(['tahun_anggaran' => self::TAHUN, 'id_periode_spd' => PeriodeSpd::where('nama_periode_spd', 'Triwulan')->value('id'),
            'id_penerbitan_spd' => PenerbitanSpd::where('nama_penerbitan_spd', 'Per Sub Kegiatan')->value('id')]);
        foreach (['diotorisasi_bud' => 500000, 'draft' => 100000] as $status => $nilai) {
            $spd = DB::table('spd')->insertGetId(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_kebijakan_spd' => $k->id, 'id_unit' => $this->unitA,
                'nomor_spd' => $status === 'draft' ? null : '001/SPD/2026', 'nomor_urut' => $status === 'draft' ? null : 1,
                'tanggal_dibuat' => '2026-01-02', 'bulan_terbit' => 1, 'jenis_periode' => 'triwulan', 'urutan_periode' => 1, 'periode_bulan_awal' => 1,
                'periode_bulan_akhir' => 3, 'status' => $status, 'tanggal_otorisasi' => $status === 'draft' ? null : '2026-01-05']);
            DB::table('spd_rincian')->insert(['id_spd' => $spd, 'level' => 'sub_kegiatan', 'id_sub_keg_bl' => $this->id, 'nilai' => $nilai]);
            $status === 'draft' ? $this->spdDraft = $spd : $this->spdSah = $spd;
        }
    }
}
