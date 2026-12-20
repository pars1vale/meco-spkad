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

    /**
     * DPA pembiayaan sah unit B (SKPKD) pada jadwal DPA aktif (jalan pintas DB; panggil setelah dpaAktif()/siapSpd()):
     * 6.1.01.01.01.0001 SiLPA Rp 50.000.000 dan 6.2.02.01.01.0001 Penyertaan modal Rp 20.000.000.
     *
     * @return array{silpa: int, penyertaan: int} id dpa_rincian
     */
    protected function dpaPembiayaan(): array
    {
        $dpa = DB::table('dpa')->insertGetId(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitB, 'jenis' => 'pembiayaan',
            'total_anggaran' => 70000000, 'status' => 'dikunci']);
        $hasil = [];
        foreach (['silpa' => ['6.1.01.01.01.0001', 'SiLPA Tahun Sebelumnya', 50000000], 'penyertaan' => ['6.2.02.01.01.0001', 'Penyertaan Modal BUMD', 20000000]] as $k => [$kode, $nama, $nilai]) {
            $akun = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => $kode, 'nama_akun' => $nama, 'level' => 6, 'jenis_akun' => 'pembiayaan']);
            $rka = DB::table('rka_pembiayaan')->insertGetId(['id_jadwal' => $this->jadwal, 'id_unit' => $this->unitB, 'id_akun' => $akun, 'uraian' => $nama, 'nilai' => $nilai, 'status' => 'divalidasi']);
            $hasil[$k] = DB::table('dpa_rincian')->insertGetId(['id_dpa' => $dpa, 'id_rka_pembiayaan' => $rka, 'id_akun' => $akun, 'uraian' => $nama,
                'volume_total' => 1, 'harga_satuan' => $nilai, 'total_harga' => $nilai, 'urutan' => count($hasil) + 1]);
        }

        return $hasil;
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
