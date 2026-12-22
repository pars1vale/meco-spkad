<?php

namespace Tests\Feature\Laporan;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Penganggaran\PenganggaranTestCase;

/** Langkah 13d1: Laporan Anggaran — Rekap APBD per SKPD / urusan / program / akun / sumber dana / label, cakupan unit, unduh CSV. */
class LaporanAnggaranTest extends PenganggaranTestCase
{
    private int $docA;

    private function siapkanData(): void
    {
        $this->siapkanRka();
        foreach (['4' => 'PENDAPATAN DAERAH', '4.1' => 'PAD', '4.1.01' => 'Pajak Daerah', '5' => 'BELANJA DAERAH', '5.1' => 'Belanja Operasi',
            '5.1.02' => 'Belanja Barang dan Jasa', '5.1.05' => 'Belanja Hibah', '6' => 'PEMBIAYAAN DAERAH', '6.1' => 'Penerimaan Pembiayaan',
            '6.1.01' => 'SiLPA', '6.2' => 'Pengeluaran Pembiayaan', '6.2.02' => 'Penyertaan Modal'] as $kode => $nama) {
            DB::table('akun')->insert(['tahun_anggaran' => self::TAHUN, 'kode_akun' => $kode, 'nama_akun' => $nama, 'level' => substr_count($kode, '.') + 1]);
        }

        // unit A: sub kegiatan 0001 pagu 2 jt (DAU 1 jt + DAK 1 jt), rincian hibah 900 rb (DAU) + barang 150 rb (DAK)
        $hibah = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '5.1.05.05.01.0001', 'nama_akun' => 'Hibah', 'level' => 6, 'jenis_akun' => 'belanja']);
        DB::table('standar_harga_rek_belanja')->insert(['id_standar_harga' => $this->ssh, 'id_akun' => $hibah]);
        $this->docA = $this->dokumen('2000000', ['DAU' => '1000000', 'DAK' => '1000000']);
        $kel = $this->kelompok($this->docA, 'subtitle', 'Belanja');
        $this->kirim('POST', "/penganggaran/rka-belanja/{$this->docA}/rincian", $this->dataRincian($this->docA, $kel, ['id_akun' => $hibah, 'ppn_persen' => 0]))->assertCreated();
        $this->kirim('POST', "/penganggaran/rka-belanja/{$this->docA}/rincian", $this->dataRincian($this->docA, $kel, ['ppn_persen' => 0,
            'id_sumberdana_subkeg' => $this->idDana($this->docA, 'DAK'), 'koefisien' => [['volume' => 1, 'id_satuan' => $this->satuan['Orang']]]]))->assertCreated();

        // unit B: sub kegiatan 0002 belum dirinci, pagu indikatif 500 rb
        DB::table('sub_keg_bl')->insert(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitB, 'id_sub_kegiatan' => $this->sub['0002'],
            'pagu_indikatif' => 500000, 'status' => 'draft']);
        // sub kegiatan tanpa pagu sama sekali: tidak muncul sebagai "belum dirinci"
        DB::table('sub_keg_bl')->insert(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitB, 'id_sub_kegiatan' => $this->sub['0003'],
            'pagu_indikatif' => 0, 'status' => 'draft']);

        $pend = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '4.1.01.01.01.0001', 'nama_akun' => 'Pajak', 'level' => 6, 'jenis_akun' => 'pendapatan']);
        DB::table('rka_pendapatan')->insert(['id_jadwal' => $this->jadwal, 'id_unit' => $this->unitA, 'id_akun' => $pend, 'uraian' => 'Pajak', 'nilai' => 3000000, 'status' => 'draft']);
        foreach (['6.1.01.01.01.0001' => 500000, '6.2.02.01.01.0001' => 200000] as $kode => $nilai) {
            $akun = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => $kode, 'nama_akun' => 'Pembiayaan', 'level' => 6, 'jenis_akun' => 'pembiayaan']);
            DB::table('rka_pembiayaan')->insert(['id_jadwal' => $this->jadwal, 'id_unit' => $this->unitA, 'id_akun' => $akun, 'uraian' => 'P', 'nilai' => $nilai, 'status' => 'draft']);
        }

        // label prioritas + SPM pada sub kegiatan unit A
        $lp = DB::table('label_prioritas')->insertGetId(['level' => 'kabkota', 'nama_label' => 'Prioritas Daerah', 'tahun_awal' => 2025]);
        DB::table('sub_keg_bl_label')->insert(['id_sub_keg_bl' => $this->docA, 'id_label_prioritas' => $lp]);
        $spm = DB::table('spm_label')->insertGetId(['abjad_spm' => 'A', 'spm_teks' => 'Pendidikan', 'kode_layanan' => '1', 'layanan_teks' => 'PAUD', 'tahun_anggaran' => self::TAHUN]);
        DB::table('mapping_spm_subkegiatan')->insert(['id_spm_label' => $spm, 'id_sub_kegiatan' => $this->sub['0001'], 'tahun_anggaran' => self::TAHUN]);
    }

    private function laporan(array $q = [], $user = null)
    {
        return $this->actingAs($user ?? $this->tapd)->withSession(['tahun_anggaran' => self::TAHUN])->get('/laporan/anggaran?'.http_build_query($q));
    }

    /** @return list<array{0: int, 1: string, 2: ?int, 3: array}> */
    private function ringkas($res): array
    {
        return array_map(fn ($b) => [$b['level'], $b['kode'], $b['sub_kegiatan'], $b['nilai']], $res->viewData('rekap')['baris']);
    }

    public function test_rekap_apbd_per_pengelompokan(): void
    {
        $this->siapkanData();

        // ringkasan & per SKPD (bawaan)
        $res = $this->laporan()->assertOk()->assertSee('id="la_tabel"', false)->assertSee('Dinas Kesehatan');
        $this->assertSame(['pendapatan' => '3000000.00', 'belanja' => '1550000.00', 'surplus' => '1450000.00', 'penerimaan' => '500000.00',
            'pengeluaran' => '200000.00', 'netto' => '300000.00', 'silpa' => '1750000.00'], $res->viewData('ringkasan'));
        $this->assertSame([
            [1, '1.01.0.00.0.00.01.0000', 1, ['pendapatan' => '3000000.00', 'belanja' => '1050000.00', 'penerimaan' => '500000.00', 'pengeluaran' => '200000.00']],
            [1, '1.02.0.00.0.00.01.0000', 2, ['pendapatan' => '0.00', 'belanja' => '500000.00', 'penerimaan' => '0.00', 'pengeluaran' => '0.00']],
        ], $this->ringkas($res));
        $this->assertSame('1550000.00', $res->viewData('rekap')['total']['belanja']);

        // urusan → bidang urusan; program → kegiatan
        $this->assertSame([[1, '1', 3, ['belanja' => '1550000.00']], [2, '1.01', 3, ['belanja' => '1550000.00']]], $this->ringkas($this->laporan(['per' => 'urusan'])));
        $this->assertSame([[1, '1.01.02', 3, ['belanja' => '1550000.00']], [2, '1.01.02.2.01', 3, ['belanja' => '1550000.00']]], $this->ringkas($this->laporan(['per' => 'program'])));

        // struktur APBD per akun: belanja belum dirinci jadi kelompok 5.x, total belanja tetap 1.550.000
        $this->assertSame([
            [1, '4', null, ['nilai' => '3000000.00']], [2, '4.1', null, ['nilai' => '3000000.00']], [3, '4.1.01', null, ['nilai' => '3000000.00']],
            [1, '5', null, ['nilai' => '1550000.00']], [2, '5.1', null, ['nilai' => '1050000.00']], [3, '5.1.02', null, ['nilai' => '150000.00']],
            [3, '5.1.05', null, ['nilai' => '900000.00']], [2, '5.x', 1, ['nilai' => '500000.00']],
            [1, '6', null, ['nilai' => '300000.00']], [2, '6.1', null, ['nilai' => '500000.00']], [3, '6.1.01', null, ['nilai' => '500000.00']],
            [2, '6.2', null, ['nilai' => '200000.00']], [3, '6.2.02', null, ['nilai' => '200000.00']],
        ], $this->ringkas($this->laporan(['per' => 'akun'])->assertSee('Belanja Hibah')->assertSee('PEMBIAYAAN DAERAH (NETTO)')->assertSee('Belanja belum dirinci (pagu indikatif 1 sub kegiatan)')));

        // sumber dana: dari rincian + baris belum dirinci
        $res = $this->laporan(['per' => 'sumber_dana']);
        $this->assertSame([[1, 'DAK', 1, ['belanja' => '150000.00']], [1, 'DAU', 1, ['belanja' => '900000.00']], [1, '-', 1, ['belanja' => '500000.00']]], $this->ringkas($res));
        $this->assertSame('1550000.00', $res->viewData('rekap')['total']['belanja']);

        // label: tidak aditif, ada ringkasan berlabel / tanpa label
        $res = $this->laporan(['per' => 'label', 'label' => 'prioritas'])->assertSee('Prioritas Daerah');
        $this->assertSame([[1, 'kabkota', 1, ['belanja' => '1050000.00']]], $this->ringkas($res));
        $this->assertSame([1, '1050000.00', 2, '500000.00'], [$res->viewData('rekap')['ringkas_label']['berlabel']['sub_kegiatan'],
            $res->viewData('rekap')['ringkas_label']['berlabel']['nilai']['belanja'], $res->viewData('rekap')['ringkas_label']['tanpa']['sub_kegiatan'],
            $res->viewData('rekap')['ringkas_label']['tanpa']['nilai']['belanja']]);
        $this->assertSame([[1, 'A · 1', 1, ['belanja' => '1050000.00']]], $this->ringkas($this->laporan(['per' => 'label', 'label' => 'spm'])));
        $this->assertSame([], $this->ringkas($this->laporan(['per' => 'label', 'label' => 'kemiskinan'])));

        // filter unit B saja
        $res = $this->laporan(['unit' => $this->unitB]);
        $this->assertSame(['500000.00', '0.00'], [$res->viewData('ringkasan')['belanja'], $res->viewData('ringkasan')['pendapatan']]);
        $this->assertSame([[1, '1.02.0.00.0.00.01.0000', 2, ['pendapatan' => '0.00', 'belanja' => '500000.00', 'penerimaan' => '0.00', 'pengeluaran' => '0.00']]], $this->ringkas($res));
    }

    public function test_cakupan_unit_dan_unduh_csv(): void
    {
        $this->siapkanData();

        // operator unit A hanya melihat unitnya; unit B di luar cakupan → 404
        $res = $this->laporan([], $this->operator)->assertOk()->assertDontSee('Dinas Kesehatan');
        $this->assertSame('1050000.00', $res->viewData('ringkasan')['belanja']);
        $this->laporan(['unit' => $this->unitB], $this->operator)->assertNotFound();

        // tanpa permission
        $this->laporan([], $this->userUnit('bendahara-pengeluaran', $this->unitA))->assertForbidden();

        // CSV: BOM, titik koma, desimal koma
        $csv = $this->laporan(['per' => 'sumber_dana', 'format' => 'csv'])->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertDownload('rekap-apbd-sumber_dana-2026.csv')->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Belanja;1550000,00', $csv);
        $this->assertStringContainsString('1;DAU;DAU;1;900000,00', $csv);
        $this->assertStringContainsString(';;JUMLAH;;1550000,00', $csv);

    }

    public function test_tanpa_jadwal(): void
    {
        DB::table('jadwal')->delete();
        $this->laporan()->assertOk()->assertSee('id="la_kosong"', false);
    }
}
