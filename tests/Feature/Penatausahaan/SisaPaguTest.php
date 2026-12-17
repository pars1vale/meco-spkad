<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Spd\KebijakanSpd;
use App\Models\Spd\PenerbitanSpd;
use App\Models\Spd\PeriodeSpd;
use App\Models\User;
use App\Services\Penatausahaan\SisaPaguService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Dpa\DpaTestCase;

/**
 * Langkah 12a: posisi pagu per rincian DPA aktif (pagu, realisasi LS/SPJ, outstanding, sisa, posisi SPD) dan modal F03.
 * Fixture: satu rincian DPA unit A, sub kegiatan 0001, pagu Rp 999.000.
 */
class SisaPaguTest extends DpaTestCase
{
    private User $bendaharaA;

    private int $dpaRincian;

    private int $pihak;

    private int $rkud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bendaharaA = $this->userUnit('bendahara-pengeluaran', $this->unitA);
        $this->pihak = DB::table('pihak_ketiga')->insertGetId(['jenis' => 'rekanan', 'nama' => 'CV Maju', 'active' => true]);
        $bank = DB::table('bank')->insertGetId(['kode_bank' => '002', 'nama_bank' => 'Bank Papua']);
        $jenis = DB::table('jenis_rkud')->insertGetId(['kode_jenis_rkud' => 'UTAMA', 'nama_jenis_rkud' => 'RKUD Utama']);
        $this->rkud = DB::table('rkud')->insertGetId(['id_jenis_rkud' => $jenis, 'id_bank' => $bank, 'nama_rekening' => 'Kas Daerah', 'nomor_rekening' => '1']);
    }

    /** DPA aktif + kebijakan Triwulan/Per Sub Kegiatan + SPD sah Rp 500.000 (dan SPD draft yang tidak dihitung). */
    private function siap(): void
    {
        $this->dpaAktif();
        $this->dpaRincian = (int) DB::table('dpa_rincian')->whereNotNull('id_rincian_asal')->value('id');
        $k = KebijakanSpd::query()->create(['tahun_anggaran' => self::TAHUN, 'id_periode_spd' => PeriodeSpd::where('nama_periode_spd', 'Triwulan')->value('id'),
            'id_penerbitan_spd' => PenerbitanSpd::where('nama_penerbitan_spd', 'Per Sub Kegiatan')->value('id')]);
        foreach (['diotorisasi_bud' => 500000, 'draft' => 100000] as $status => $nilai) {
            $spd = DB::table('spd')->insertGetId(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_kebijakan_spd' => $k->id, 'id_unit' => $this->unitA,
                'tanggal_dibuat' => '2026-01-02', 'bulan_terbit' => 1, 'jenis_periode' => 'triwulan', 'urutan_periode' => 1, 'periode_bulan_awal' => 1,
                'periode_bulan_akhir' => 3, 'status' => $status, 'tanggal_otorisasi' => $status === 'draft' ? null : '2026-01-05']);
            DB::table('spd_rincian')->insert(['id_spd' => $spd, 'level' => 'sub_kegiatan', 'id_program' => null, 'id_sub_keg_bl' => $this->id, 'nilai' => $nilai]);
        }
    }

    private function spp(string $jenis, int $nilai, string $status = 'draft', string $tanggal = '2026-02-01'): int
    {
        $spp = DB::table('spp')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => $jenis, 'tanggal_spp' => $tanggal,
            'uraian' => "SPP $jenis", 'nilai_spp' => $nilai, 'status' => $status, 'id_pihak_ketiga' => $this->pihak,
            'id_rekening_skpd' => in_array($jenis, ['UP', 'GU', 'TU'], true) ? $this->rekening() : null]);
        if ($jenis !== 'UP') {
            DB::table('spp_rincian')->insert(['id_spp' => $spp, 'id_dpa_rincian' => $this->dpaRincian, 'id_akun' => $this->akun,
                'id_rincian_akar' => $this->rincian, 'nilai' => $nilai]);
        }

        return $spp;
    }

    private function rekening(): int
    {
        return DB::table('rekening_skpd')->where('id_unit', $this->unitA)->value('id')
            ?? DB::table('rekening_skpd')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_bank' => DB::table('bank')->value('id'),
                'no_rekening' => '9', 'nama_rekening' => 'Bendahara']);
    }

    private function sp2d(int $spp, string $status = 'diterbitkan', string $tanggal = '2026-02-10'): void
    {
        $nilai = DB::table('spp')->where('id', $spp)->value('nilai_spp');
        $spm = DB::table('spm')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_spp' => $spp, 'jenis' => 'LS_BARJAS',
            'tanggal_spm' => $tanggal, 'nilai_spm' => $nilai, 'nilai_bersih' => $nilai, 'status' => 'diterima_bud']);
        DB::table('sp2d')->insert(['tahun_anggaran' => self::TAHUN, 'id_spm' => $spm, 'id_unit_bud' => $this->unitB, 'id_rkud' => $this->rkud,
            'id_pihak_ketiga' => $this->pihak, 'tanggal_sp2d' => $tanggal, 'nilai_brutto' => $nilai, 'nilai_netto' => $nilai, 'status' => $status]);
    }

    private function spj(int $nilai, string $status, ?string $sah = null): int
    {
        $spj = DB::table('spj')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'UP_GU', 'periode_awal' => '2026-02-01',
            'periode_akhir' => '2026-02-28', 'total_spj' => $nilai, 'status' => $status, 'tanggal_pengesahan' => $sah]);
        DB::table('spj_rincian')->insert(['id_spj' => $spj, 'id_dpa_rincian' => $this->dpaRincian, 'id_akun' => $this->akun, 'id_rincian_akar' => $this->rincian,
            'tanggal_bukti' => '2026-02-15', 'nomor_bukti' => 'BKT-1', 'uraian' => 'Honor', 'nilai' => $nilai]);

        return $spj;
    }

    private function posisi(array $param = [], ?User $user = null)
    {
        return $this->kirim('GET', '/penatausahaan/sisa-pagu/rincian?'.http_build_query($param + ['unit' => $this->unitA]), user: $user ?? $this->bendaharaA);
    }

    public function test_tanpa_dpa_aktif_dan_cakupan(): void
    {
        $this->posisi()->assertOk()->assertJsonPath('pesan', 'Belum ada jadwal DPA aktif pada TA ini.')->assertJsonCount(0, 'data');

        $this->dpaAktif();
        $this->posisi()->assertOk()->assertJsonPath('pesan', 'Kebijakan SPD TA ini belum diatur; sisa SPD belum dapat dihitung.')
            ->assertJsonPath('data.0.tersedia', '0.00')->assertJsonPath('data.0.sisa_spd', null);
        $this->posisi(['unit' => $this->unitB])->assertStatus(404); // unit lain di luar cakupan bendahara A
        $this->posisi(user: User::factory()->create())->assertForbidden(); // tanpa izin SPP/SPJ/monitoring
        $this->posisi(user: $this->bud)->assertOk(); // monitoring-pagu.view, semua unit

        $this->assertSame(['Kebijakan SPD TA ini belum diatur; belanja belum dapat dibebankan.'],
            app(SisaPaguService::class)->periksa($this->unitA, [DB::table('dpa_rincian')->value('id') => 1], ['tahun' => self::TAHUN]));
    }

    public function test_pagu_realisasi_outstanding_dan_spd(): void
    {
        $this->siap();
        $this->posisi()->assertOk()->assertJsonPath('pesan', null)->assertJsonPath('level_spd', 'Sub Kegiatan')
            ->assertJsonPath('data.0.id', $this->dpaRincian)->assertJsonPath('data.0.pagu', '999000.00')
            ->assertJsonPath('data.0.realisasi', '0.00')->assertJsonPath('data.0.outstanding', '0.00')->assertJsonPath('data.0.sisa', '999000.00')
            ->assertJsonPath('data.0.spd', '500000.00')->assertJsonPath('data.0.sisa_spd', '500000.00')->assertJsonPath('data.0.tersedia', '500000.00');

        // SPP UP tidak mengurangi pagu; SPP LS draft = outstanding
        $this->spp('UP', 50000000, 'disetujui');
        $ls = $this->spp('LS_BARJAS', 200000);
        $this->posisi()->assertJsonPath('data.0.outstanding', '200000.00')->assertJsonPath('data.0.sisa', '799000.00')
            ->assertJsonPath('data.0.sisa_spd', '300000.00')->assertJsonPath('data.0.tersedia', '300000.00');
        // SPP yang sedang diubah tidak dihitung
        $this->posisi(['kecuali_spp' => $ls])->assertJsonPath('data.0.outstanding', '0.00');

        // SP2D terbit → realisasi LS
        $this->sp2d($ls);
        $this->posisi()->assertJsonPath('data.0.realisasi_ls', '200000.00')->assertJsonPath('data.0.outstanding', '0.00')->assertJsonPath('data.0.sisa', '799000.00');
        // posisi per tanggal sebelum SP2D: masih outstanding
        $this->assertSame('200000.00', app(SisaPaguService::class)->rincian($this->unitA, ['tahun' => self::TAHUN, 'per' => '2026-02-05'])->first()['outstanding']);

        // SPJ belum disahkan = outstanding; disahkan = realisasi
        $spj = $this->spj(50000, 'diajukan');
        $this->posisi()->assertJsonPath('data.0.outstanding', '50000.00')->assertJsonPath('data.0.sisa', '749000.00');
        $this->posisi(['kecuali_spj' => $spj])->assertJsonPath('data.0.outstanding', '0.00');
        DB::table('spj')->where('id', $spj)->update(['status' => 'disahkan_ppk', 'tanggal_pengesahan' => '2026-03-01']);
        $this->posisi()->assertJsonPath('data.0.realisasi_spj', '50000.00')->assertJsonPath('data.0.realisasi', '250000.00')
            ->assertJsonPath('data.0.sisa', '749000.00')->assertJsonPath('data.0.sisa_spd', '250000.00')->assertJsonPath('data.0.tersedia', '250000.00');

        // SPP dibatalkan & SP2D dibatalkan tidak dihitung
        $batal = $this->spp('LS_BARJAS', 100000, 'dibatalkan');
        $sp2dBatal = $this->spp('LS_BARJAS', 70000, 'disetujui');
        $this->sp2d($sp2dBatal, 'dibatalkan');
        $this->posisi()->assertJsonPath('data.0.outstanding', '70000.00')->assertJsonPath('data.0.realisasi', '250000.00');

        // cari
        $this->posisi(['q' => 'tidak-ada'])->assertJsonCount(0, 'data')->assertJsonPath('pesan', null);
        $this->posisi(['q' => '5.1.02.01'])->assertJsonCount(1, 'data');
        $this->assertNotNull($batal);
    }

    public function test_periksa_batas_pagu_dan_spd(): void
    {
        $this->siap();
        $svc = app(SisaPaguService::class);
        $o = ['tahun' => self::TAHUN];

        $this->assertSame([], $svc->periksa($this->unitA, [$this->dpaRincian => 500000], $o));
        $this->assertSame(['1.01.02.2.01.0001 · 5.1.02.01.01.0026 Narasumber: nilai Rp 500.000,01 melebihi sisa SPD Rp 500.000,00 (SPD kumulatif Rp 500.000,00).'],
            $svc->periksa($this->unitA, [$this->dpaRincian => '500000.01'], $o));
        // SPJ tidak dibatasi SPD, hanya sisa pagu
        $this->assertSame([], $svc->periksa($this->unitA, [$this->dpaRincian => 999000], $o + ['cek_spd' => false]));
        $this->assertSame(['1.01.02.2.01.0001 · 5.1.02.01.01.0026 Narasumber: nilai Rp 999.000,01 melebihi sisa pagu Rp 999.000,00.'],
            $svc->periksa($this->unitA, [$this->dpaRincian => '999000.01'], $o + ['cek_spd' => false]));
        $this->assertSame(['Rincian DPA #999999 tidak tersedia pada DPA aktif unit ini.'], $svc->periksa($this->unitA, [999999 => 1], $o));
        $this->assertSame(['Rincian DPA #'.$this->dpaRincian.' tidak tersedia pada DPA aktif unit ini.'], $svc->periksa($this->unitB, [$this->dpaRincian => 1], $o));

        // dokumen yang diubah dikecualikan
        $ls = $this->spp('LS_BARJAS', 400000);
        $this->assertCount(1, $svc->periksa($this->unitA, [$this->dpaRincian => 400000], $o));
        $this->assertSame([], $svc->periksa($this->unitA, [$this->dpaRincian => 400000], $o + ['kecuali_spp' => $ls]));
    }

    public function test_komponen_modal_terpasang(): void
    {
        $html = view('components.pilih-rincian-dpa')->render();
        $this->assertStringContainsString('id="modal_pilih_rincian_dpa"', $html);
        $this->assertStringContainsString(route('penatausahaan.sisa-pagu.rincian'), $html);
        $this->assertFileExists(public_path('assets/js/shared/pilih-rincian-dpa.js'));
    }
}
