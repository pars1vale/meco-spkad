<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Sistem\Penomoran;
use App\Models\User;
use App\Services\Penatausahaan\SisaPaguService;
use Illuminate\Support\Facades\DB;

/** Langkah 12d: terima/tolak SPM oleh BUD, terbitkan SP2D (RKUD, nomor resmi, tujuan bayar), cairkan, batal. */
class Sp2dTest extends PenatausahaanTestCase
{
    private User $bendaharaA;

    private User $ppkA;

    private User $kuasaBud;

    private int $spp;

    private int $spm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bendaharaA = $this->userUnit('bendahara-pengeluaran', $this->unitA);
        $this->ppkA = $this->userUnit('ppk-skpd', $this->unitA);
        $this->kuasaBud = $this->userUnit('kuasa-bud', $this->unitB);
        $this->jadikanPejabat($this->kuasaBud, 'KUASA_BUD');
        $this->siapSpd();
        foreach (['spp' => '{URUT}/SPP/{TAHUN}', 'spm' => '{URUT}/SPM/{TAHUN}', 'sp2d' => '{URUT}/SP2D/{JENIS}/{TAHUN}'] as $jenis => $format) {
            Penomoran::query()->create(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => $jenis, 'cakupan' => 'global', 'format_nomor' => $format,
                'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'ajukan']);
        }
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['id_bank' => $this->bank, 'no_rekening' => '123456', 'nama_rekening' => 'CV Maju']);
        $this->spp = $this->sppDisetujui();
        $this->spm = $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $this->spp, 'tanggal_spm' => '2026-02-03'], $this->ppkA)->assertCreated()->json('id');
        $this->kirim('POST', "/penatausahaan/spm/{$this->spm}/aksi/kirim-bud", [], $this->pa)->assertOk();
    }

    /** SPP LS Rp 300.000 dengan potongan PPh 21 Rp 8.000, tanggal 01-02-2026, sudah disetujui PPK-SKPD. */
    private function sppDisetujui(): int
    {
        $id = $this->kirim('POST', '/penatausahaan/spp', ['id_unit' => $this->unitA, 'jenis' => 'LS_BARJAS', 'tanggal_spp' => '2026-02-01',
            'id_spd' => $this->spdSah, 'id_pihak_ketiga' => $this->pihak, 'uraian' => 'Pembayaran narasumber'], $this->bendaharaA)->assertCreated()->json('id');
        $this->kirim('PUT', "/penatausahaan/spp/$id/rincian", ['baris' => [['id_dpa_rincian' => $this->dpaRincian, 'nilai' => 300000]]], $this->bendaharaA)->assertOk();
        $pfk = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '2.1.01.01.01.0004', 'nama_akun' => 'Utang PPh 21', 'level' => 6]);
        $this->kirim('PUT', "/penatausahaan/spp/$id/potongan", ['baris' => [['jenis_pajak' => 'PPh21', 'id_akun_potongan' => $pfk, 'nilai' => 8000]]], $this->bendaharaA)->assertOk();
        foreach ([['ajukan', $this->bendaharaA], ['verifikasi', $this->ppkA], ['setujui', $this->ppkA]] as [$aksi, $user]) {
            $this->kirim('POST', "/penatausahaan/spp/$id/aksi/$aksi", [], $user)->assertOk();
        }

        return $id;
    }

    private function spmAksi(string $aksi, User $user, array $data = [])
    {
        return $this->kirim('POST', "/penatausahaan/spm/{$this->spm}/aksi/$aksi", $data, $user);
    }

    private function terbitkan(array $data = [], ?User $user = null)
    {
        return $this->kirim('POST', '/penatausahaan/sp2d', $data + ['id_spm' => $this->spm, 'tanggal_sp2d' => '2026-02-05', 'id_rkud' => $this->rkud], $user ?? $this->kuasaBud);
    }

    private function aksi(int $id, string $aksi, array $data = [], ?User $user = null)
    {
        return $this->kirim('POST', "/penatausahaan/sp2d/$id/aksi/$aksi", $data, $user ?? $this->kuasaBud);
    }

    private function posisi(): array
    {
        $this->actingAs($this->bendaharaA);

        return app(SisaPaguService::class)->rincian($this->unitA, ['tahun' => self::TAHUN])->first();
    }

    public function test_terima_dan_tolak_spm(): void
    {
        $this->halaman('/penatausahaan/sp2d', $this->kuasaBud)->assertOk()->assertSee('id="sp2d_menunggu"', false)->assertSee('001/SPM/2026')
            ->assertSee('Tidak ada SPM diterima yang menunggu SP2D.');
        $this->halaman('/penatausahaan/sp2d', $this->bud)->assertOk()->assertSee('id="sp2d_menunggu"', false)->assertDontSee('id="sp2d_antrian"', false);
        $this->halaman('/penatausahaan/sp2d', $this->pa)->assertOk()->assertSee('id="sp2d_info"', false)->assertDontSee('id="sp2d_menunggu"', false);
        $this->halaman("/penatausahaan/spm/{$this->spm}/rincian", $this->kuasaBud)->assertOk()->assertSee('siap diterima BUD')->assertSee('id="spm_terima"', false);

        // hanya BUD/Kuasa BUD; tolak wajib alasan; aturan diperiksa ulang saat diterima
        $this->spmAksi('terima', $this->pa)->assertUnprocessable()->assertJsonPath('message', 'Anda tidak memiliki hak untuk aksi "terima".');
        $this->spmAksi('tolak', $this->kuasaBud)->assertUnprocessable()->assertJsonPath('message', 'Alasan wajib diisi.');
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['active' => false]);
        $this->spmAksi('terima', $this->kuasaBud)->assertUnprocessable()
            ->assertJsonPath('message', 'SPM belum dapat diterima: Pihak ketiga penerima SPP tidak ditemukan atau sudah nonaktif.');
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['active' => true]);

        // tolak → PA/KPA membatalkan → SPP kembali ke antrian SPM
        $this->spmAksi('tolak', $this->kuasaBud, ['alasan' => 'Kode billing kedaluwarsa'])->assertOk();
        $this->assertDatabaseHas('spm', ['id' => $this->spm, 'status' => 'ditolak', 'alasan_tolak' => 'Kode billing kedaluwarsa']);
        $this->spmAksi('batal', $this->pa, ['alasan' => 'Disusun ulang'])->assertOk();
        $this->kirim('GET', '/penatausahaan/spm/opsi-spp', user: $this->ppkA)->assertJsonPath('results.0.id', $this->spp);

        // SPM baru → kirim → terima
        $this->spm = $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $this->spp, 'tanggal_spm' => '2026-02-04'], $this->ppkA)->json('id');
        $this->spmAksi('kirim-bud', $this->pa)->assertOk();
        $this->spmAksi('terima', $this->bud)->assertOk();
        $this->assertDatabaseHas('spm', ['id' => $this->spm, 'status' => 'diterima_bud', 'nomor_spm' => '002/SPM/2026']);
        $this->kirim('GET', '/penatausahaan/sp2d/opsi-spm', user: $this->kuasaBud)->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $this->spm);
        $this->kirim('GET', '/penatausahaan/sp2d/opsi-spm', user: $this->bud)->assertForbidden();
    }

    public function test_terbitkan_sp2d(): void
    {
        $this->terbitkan()->assertUnprocessable()->assertJsonPath('message', 'SPM harus SPM yang sudah diterima BUD dan belum diterbitkan SP2D.');
        $this->spmAksi('terima', $this->kuasaBud)->assertOk();
        $this->halaman('/penatausahaan/sp2d', $this->kuasaBud)->assertOk()->assertSee('id="sp2d_antrian"', false)->assertSee('Terbitkan SP2D');

        // hak, pejabat, tanggal, RKUD, rekening penerima
        $this->terbitkan(user: $this->bud)->assertForbidden();
        $lain = $this->userUnit('kuasa-bud', $this->unitB);
        $this->terbitkan(user: $lain)->assertUnprocessable()
            ->assertJsonPath('message', 'Anda belum ditetapkan sebagai Kuasa BUD / BUD aktif. Tetapkan di menu Pengaturan → Pejabat Pengelola Keuangan.');
        $this->terbitkan(['tanggal_sp2d' => '2026-02-02'])->assertUnprocessable()->assertJsonPath('message', 'Tanggal SP2D tidak boleh sebelum tanggal SPM (03-02-2026).');
        $this->terbitkan(['tanggal_sp2d' => '2027-01-02'])->assertUnprocessable()->assertJsonPath('message', 'Tanggal SP2D harus dalam TA 2026.');
        $this->terbitkan(['id_rkud' => 999999])->assertUnprocessable()->assertJsonPath('message', 'RKUD sumber dana tidak ditemukan.');
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['no_rekening' => null]);
        $this->terbitkan()->assertUnprocessable()->assertJsonPath('message', 'Rekening bank pihak ketiga penerima belum lengkap; lengkapi di menu Pihak Ketiga.');
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['no_rekening' => '123456']);
        $this->assertSame('300000.00', $this->posisi()['outstanding']);

        // terbit: nilai dari SPM, tujuan = pihak ketiga, unit BUD = unit jabatan Kuasa BUD, nomor resmi, snapshot penandatangan
        $id = $this->terbitkan()->assertCreated()->json('id');
        $this->assertDatabaseHas('sp2d', ['id' => $id, 'id_spm' => $this->spm, 'tahun_anggaran' => self::TAHUN, 'id_unit_bud' => $this->unitB, 'id_rkud' => $this->rkud,
            'id_pihak_ketiga' => $this->pihak, 'id_rekening_skpd' => null, 'nilai_brutto' => 300000, 'nilai_potongan' => 8000, 'nilai_netto' => 292000,
            'status' => 'diterbitkan', 'nomor_sp2d' => '001/SP2D/LS_BARJAS/2026']);
        $this->assertDatabaseHas('approval_log', ['dokumen_type' => 'sp2d', 'dokumen_id' => $id, 'langkah' => 'terbitkan', 'status_dari' => null, 'status_ke' => 'diterbitkan']);
        $this->assertDatabaseHas('dokumen_penandatangan', ['dokumen_type' => 'sp2d', 'dokumen_id' => $id, 'peran' => 'kuasa_bud', 'tanggal' => '2026-02-05']);

        // realisasi LS diakui; satu SPM satu SP2D aktif; tidak dapat diubah/dihapus
        $p = $this->posisi();
        $this->assertSame(['300000.00', '0.00', '699000.00'], [$p['realisasi_ls'], $p['outstanding'], $p['sisa']]);
        $this->terbitkan()->assertUnprocessable();
        $this->kirim('PUT', "/penatausahaan/sp2d/$id", ['id_spm' => $this->spm, 'tanggal_sp2d' => '2026-02-06', 'id_rkud' => $this->rkud], $this->kuasaBud)->assertUnprocessable();
        $this->kirim('DELETE', "/penatausahaan/sp2d/$id", user: $this->kuasaBud)->assertUnprocessable();
        $this->spmAksi('tolak', $this->kuasaBud, ['alasan' => 'x'])->assertUnprocessable()
            ->assertJsonPath('message', 'SPM sudah diterbitkan SP2D; batalkan SP2D-nya terlebih dahulu.');

        // daftar & halaman, dibatasi cakupan unit
        $this->kirim('GET', '/penatausahaan/sp2d/data?draw=1&start=0&length=10', user: $this->bendaharaA)
            ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.tujuan_teks', 'CV Maju')->assertJsonPath('data.0._boleh.edit', false)
            ->assertJsonMissingPath('data.0._aksi.cairkan');
        $this->kirim('GET', '/penatausahaan/sp2d/data?draw=1&start=0&length=10', user: $this->kuasaBud)
            ->assertJsonPath('data.0._aksi.cairkan', route('penatausahaan.sp2d.aksi', [$id, 'cairkan']));
        $this->kirim('GET', '/penatausahaan/sp2d/data?draw=1&start=0&length=10', user: $this->userUnit('bendahara-pengeluaran', $this->unitB))->assertJsonPath('recordsTotal', 0);
        $this->halaman("/penatausahaan/sp2d/$id/rincian", $this->kuasaBud)->assertOk()->assertSee('001/SP2D/LS_BARJAS/2026')->assertSee('292.000,00')
            ->assertSee('id="sp2d_cairkan"', false)->assertSee('id="sp2d_ttd"', false)->assertSee('Utang PPh 21');
        $this->halaman("/penatausahaan/spm/{$this->spm}/rincian", $this->pa)->assertOk()->assertSee('001/SP2D/LS_BARJAS/2026');
    }

    public function test_cairkan_dan_batal(): void
    {
        $this->spmAksi('terima', $this->kuasaBud)->assertOk();
        $id = $this->terbitkan()->json('id');

        // batal: alasan wajib; nilai kembali ke sisa pagu (outstanding lagi), SPM kembali ke antrian
        $this->aksi($id, 'batal', user: $this->pa)->assertForbidden();
        $this->aksi($id, 'batal')->assertUnprocessable()->assertJsonPath('message', 'Alasan wajib diisi.');
        $this->aksi($id, 'batal', ['alasan' => 'RKUD keliru'], $this->bud)->assertOk();
        $this->assertDatabaseHas('sp2d', ['id' => $id, 'status' => 'dibatalkan', 'alasan_batal' => 'RKUD keliru', 'nomor_sp2d' => '001/SP2D/LS_BARJAS/2026']);
        $this->assertSame(['0.00', '300000.00'], [$this->posisi()['realisasi_ls'], $this->posisi()['outstanding']]);
        $this->kirim('GET', '/penatausahaan/sp2d/opsi-spm', user: $this->kuasaBud)->assertJsonPath('results.0.id', $this->spm);
        $this->aksi($id, 'cairkan', ['tanggal_cair' => '2026-02-06', 'no_ref_bank' => 'X'])->assertUnprocessable();

        // terbitkan ulang: nomor baru, SP2D lama tetap tersimpan
        $baru = $this->terbitkan(['tanggal_sp2d' => '2026-02-06'])->assertCreated()->json('id');
        $this->assertDatabaseHas('sp2d', ['id' => $baru, 'nomor_sp2d' => '002/SP2D/LS_BARJAS/2026']);
        $this->assertSame(2, DB::table('sp2d')->where('id_spm', $this->spm)->count());

        // cairkan: tanggal & no. referensi wajib, tanggal ≥ tanggal SP2D & ≤ hari ini
        $this->aksi($baru, 'cairkan', user: $this->bud)->assertUnprocessable()->assertJsonPath('message', 'Anda tidak memiliki hak untuk aksi "cairkan".');
        $this->aksi($baru, 'cairkan', ['tanggal_cair' => '2026-02-07'])->assertUnprocessable()->assertJsonPath('message', 'Tanggal cair dan nomor referensi bank wajib diisi.');
        $this->aksi($baru, 'cairkan', ['tanggal_cair' => '2026-02-05', 'no_ref_bank' => 'TRX1'])->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal cair tidak boleh sebelum tanggal SP2D (06-02-2026).');
        $this->aksi($baru, 'cairkan', ['tanggal_cair' => now()->addDay()->toDateString(), 'no_ref_bank' => 'TRX1'])->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal cair tidak boleh melewati hari ini.');
        $this->aksi($baru, 'cairkan', ['tanggal_cair' => '2026-02-07', 'no_ref_bank' => ' TRX-0001 '])->assertOk();
        $this->assertDatabaseHas('sp2d', ['id' => $baru, 'status' => 'dicairkan', 'tanggal_cair' => '2026-02-07', 'no_ref_bank' => 'TRX-0001']);
        $this->assertSame('300000.00', $this->posisi()['realisasi_ls']);

        // dicairkan final
        $this->aksi($baru, 'batal', ['alasan' => 'x'])->assertUnprocessable();
        $this->halaman("/penatausahaan/sp2d/$baru/rincian", $this->bendaharaA)->assertOk()->assertSee('id="sp2d_cair"', false)->assertSee('TRX-0001')
            ->assertDontSee('id="sp2d_batal"', false);
        $this->assertSame(['terbitkan', 'cairkan'], DB::table('approval_log')->where('dokumen_type', 'sp2d')->where('dokumen_id', $baru)->orderBy('id')->pluck('langkah')->all());
    }
}
