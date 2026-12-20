<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\User;
use App\Services\Penatausahaan\RealisasiPendapatanService;
use Illuminate\Support\Facades\DB;

/** Langkah 12g3: STS pendapatan dari TBP, ajukan, tolak & ajukan ulang, terima Kuasa BUD (realisasi), batal. */
class StsTest extends PenatausahaanTestCase
{
    private User $bendahara;

    private User $kuasaBud;

    private int $akunPend;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapSpd();
        $this->travelTo('2026-03-15 10:00:00');
        $this->bendahara = $this->userUnit('bendahara-penerimaan', $this->unitA);
        $this->kuasaBud = $this->userUnit('kuasa-bud', $this->unitB);
        $this->akunPend = (int) DB::table('akun')->where('kode_akun', '4.1.01.01.01.0001')->value('id');
        foreach (['tbp' => '{URUT}/TBP/{TAHUN}', 'sts' => '{URUT}/STS/{TAHUN}'] as $jenis => $format) {
            DB::table('penomoran')->insert(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => $jenis, 'cakupan' => 'unit', 'format_nomor' => $format,
                'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => $jenis === 'tbp' ? 'terbit' : 'ajukan']);
        }
    }

    private function tbp(string $tanggal, int $nilai, string $penyetor = 'Hotel Sentani'): int
    {
        $id = $this->kirim('POST', '/penatausahaan/tbp', ['id_unit' => $this->unitA, 'tanggal_tbp' => $tanggal, 'cara_bayar' => 'tunai',
            'nama_penyetor' => $penyetor, 'uraian' => 'Pajak hotel'], $this->bendahara)->assertCreated()->json('id');
        $this->kirim('PUT', "/penatausahaan/tbp/$id/rincian", ['baris' => [['id_akun' => $this->akunPend, 'nilai' => $nilai]]], $this->bendahara)->assertOk();
        $this->kirim('POST', "/penatausahaan/tbp/$id/aksi/terbitkan", user: $this->bendahara)->assertOk();

        return $id;
    }

    private function posisi(): array
    {
        return app(RealisasiPendapatanService::class)->rekening($this->unitA, ['tahun' => self::TAHUN])[$this->akunPend];
    }

    public function test_alur_sts_pendapatan(): void
    {
        $t1 = $this->tbp('2026-03-02', 400000);
        $t2 = $this->tbp('2026-03-05', 250000, 'Hotel Abepura');
        $t3 = $this->tbp('2026-03-12', 100000, 'Losmen');

        $this->halaman('/penatausahaan/sts', $this->bendahara)->assertOk()->assertSee('id="sts_info"', false);
        $header = ['id_unit' => $this->unitA, 'jenis' => 'PENDAPATAN', 'tanggal_sts' => '2026-03-10', 'id_rkud' => $this->rkud, 'uraian' => 'Setor pajak hotel'];
        // jenis pengembalian tidak tersedia di menu STS pendapatan; bendahara pengeluaran tidak berhak membuat STS pendapatan
        $this->kirim('POST', '/penatausahaan/sts', ['jenis' => 'SISA_UP'] + $header, $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'Jenis STS tidak dikenal untuk menu ini.');
        $this->kirim('POST', '/penatausahaan/sts', $header, $this->userUnit('bendahara-pengeluaran', $this->unitA))->assertForbidden();
        $id = $this->kirim('POST', '/penatausahaan/sts', $header, $this->bendahara)->assertCreated()->json('id');

        // pilih TBP: hanya yang bertanggal ≤ tanggal STS (t3 tanggal 12 > 10) ditawarkan & dapat disimpan
        $this->halaman("/penatausahaan/sts/$id/rincian", $this->bendahara)->assertOk()->assertSee('Belum ada TBP yang disetor.')
            ->assertSee('001/TBP/2026')->assertSee('002/TBP/2026')->assertSee('003/TBP/2026');
        $this->kirim('PUT', "/penatausahaan/sts/$id/tbp", ['tbp' => [$t1, $t3]], $this->bendahara)->assertUnprocessable();
        $this->kirim('PUT', "/penatausahaan/sts/$id/tbp", ['tbp' => [$t1, $t2]], $this->bendahara)->assertOk();
        $this->assertSame('650000.00', DB::table('sts')->where('id', $id)->value('total'));
        // tanggal STS tidak dapat dimundurkan melewati TBP yang disetor
        $this->kirim('PUT', "/penatausahaan/sts/$id", ['tanggal_sts' => '2026-03-03'] + $header, $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'Ada TBP bertanggal setelah tanggal STS baru; keluarkan TBP tersebut terlebih dahulu.');

        // TBP yang sudah masuk STS tidak ditawarkan pada STS lain dan tidak dapat dibatalkan
        $lain = $this->kirim('POST', '/penatausahaan/sts', ['tanggal_sts' => '2026-03-14'] + $header, $this->bendahara)->assertCreated()->json('id');
        $this->kirim('PUT', "/penatausahaan/sts/$lain/tbp", ['tbp' => [$t1]], $this->bendahara)->assertUnprocessable();
        $this->kirim('POST', "/penatausahaan/tbp/$t1/aksi/batal", ['alasan' => 'x'], $this->bendahara)->assertUnprocessable();
        $p = $this->posisi();
        $this->assertSame(['750000.00', '100000.00', '650000.00', '0.00'], [$p['tbp'], $p['belum_setor'], $p['proses_setor'], $p['realisasi']]);

        // ajukan (nomor), Kuasa BUD menolak, bendahara mengajukan ulang
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/ajukan", user: $this->bendahara)->assertOk();
        $this->assertDatabaseHas('sts', ['id' => $id, 'status' => 'diajukan', 'nomor_sts' => '001/STS/2026']);
        $this->halaman('/penatausahaan/sts/penerimaan', $this->kuasaBud)->assertOk();
        $this->kirim('GET', '/penatausahaan/sts/penerimaan/data?draw=1&start=0&length=10&filter[status]=diajukan', user: $this->kuasaBud)->assertOk()
            ->assertJsonPath('recordsTotal', 1);
        $this->kirim('GET', '/penatausahaan/sts/penerimaan/data?draw=1&start=0&length=10', user: $this->bendahara)->assertForbidden();
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/terima", ['tanggal_terima' => '2026-03-11', 'no_ref_bank' => 'NK-1'], $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'Anda tidak memiliki hak untuk aksi "terima".');
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/tolak", ['alasan' => 'Nominal belum tampak di rekening koran'], $this->kuasaBud)->assertOk();
        $this->halaman("/penatausahaan/sts/$id/rincian", $this->bendahara)->assertOk()->assertSee('Alasan ditolak: Nominal belum tampak di rekening koran');
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/ajukan", user: $this->bendahara)->assertOk();

        // terima: tanggal & referensi wajib, tanggal ≥ tanggal STS dan ≤ hari ini
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/terima", ['tanggal_terima' => '2026-03-11'], $this->kuasaBud)->assertUnprocessable();
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/terima", ['tanggal_terima' => '2026-03-09', 'no_ref_bank' => 'NK-1'], $this->kuasaBud)->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal terima tidak boleh sebelum tanggal STS (10-03-2026).');
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/terima", ['tanggal_terima' => '2026-03-16', 'no_ref_bank' => 'NK-1'], $this->kuasaBud)->assertUnprocessable();
        $this->kirim('POST', "/penatausahaan/sts/$id/aksi/terima", ['tanggal_terima' => '2026-03-11', 'no_ref_bank' => 'NK-1'], $this->kuasaBud)->assertOk();
        $this->assertDatabaseHas('sts', ['id' => $id, 'status' => 'diterima_bud', 'tanggal_terima' => '2026-03-11', 'no_ref_bank' => 'NK-1']);

        // realisasi: 650.000 diakui; posisi per tanggal sebelum diterima masih 0
        $p = $this->posisi();
        $this->assertSame(['750000.00', '100000.00', '0.00', '650000.00', 43.33], [$p['tbp'], $p['belum_setor'], $p['proses_setor'], $p['realisasi'], $p['capaian']]);
        $this->assertSame('0.00', app(RealisasiPendapatanService::class)->rekening($this->unitA, ['tahun' => self::TAHUN, 'per' => '2026-03-10'])[$this->akunPend]['realisasi']);
        $this->halaman("/penatausahaan/tbp/$t1/rincian", $this->bendahara)->assertOk()->assertSee('001/STS/2026');

        // STS lain: kosong tidak dapat diajukan; draft dihapus. STS ditolak dapat dibatalkan dan TBP-nya bebas lagi
        $this->kirim('POST', "/penatausahaan/sts/$lain/aksi/ajukan", user: $this->bendahara)->assertUnprocessable()
            ->assertJsonPath('message', 'STS belum dapat diajukan: Belum ada TBP yang disetor.');
        $this->kirim('PUT', "/penatausahaan/sts/$lain/tbp", ['tbp' => [$t3]], $this->bendahara)->assertOk();
        $this->kirim('POST', "/penatausahaan/sts/$lain/aksi/ajukan", user: $this->bendahara)->assertOk();
        $this->kirim('POST', "/penatausahaan/sts/$lain/aksi/tolak", ['alasan' => 'Salah RKUD'], $this->kuasaBud)->assertOk();
        $this->kirim('POST', "/penatausahaan/sts/$lain/aksi/batal", ['alasan' => 'Diganti STS baru'], $this->bendahara)->assertOk();
        $this->assertSame('100000.00', $this->posisi()['belum_setor']);
        $this->kirim('POST', "/penatausahaan/tbp/$t3/aksi/batal", ['alasan' => 'Salah'], $this->bendahara)->assertOk();
    }
}
