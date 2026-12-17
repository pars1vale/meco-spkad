<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Sistem\Penomoran;
use App\Models\User;
use App\Services\Penatausahaan\SisaPaguService;
use Illuminate\Support\Facades\DB;

/** Langkah 12b: SPP per jenis (UP/GU/TU/LS), rincian dari DPA, potongan pajak, ajukan → verifikasi → setujui | tolak, batal. */
class SppTest extends PenatausahaanTestCase
{
    private User $bendaharaA;

    private User $bendaharaB;

    private User $ppkA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bendaharaA = $this->userUnit('bendahara-pengeluaran', $this->unitA);
        $this->bendaharaB = $this->userUnit('bendahara-pengeluaran', $this->unitB);
        $this->ppkA = $this->userUnit('ppk-skpd', $this->unitA);
    }

    private function header(array $ubah = []): array
    {
        return $ubah + ['id_unit' => $this->unitA, 'jenis' => 'LS_BARJAS', 'tanggal_spp' => '2026-02-01', 'id_spd' => $this->spdSah ?? 0,
            'id_pihak_ketiga' => $this->pihak, 'uraian' => 'Pembayaran narasumber'];
    }

    private function buatSpp(array $ubah = []): int
    {
        return $this->kirim('POST', '/penatausahaan/spp', $this->header($ubah), $this->bendaharaA)->assertCreated()->json('id');
    }

    private function rekeningDanUp(int $up = 100000000): void
    {
        DB::table('rekening_skpd')->insert(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_bank' => $this->bank, 'no_rekening' => '777',
            'nama_rekening' => 'Bendahara Disdik', 'is_active' => true]);
        DB::table('besaran_up')->insert(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'besaran_up' => $up, 'besaran_up_kkpd' => 0]);
    }

    private function penomoran(): void
    {
        Penomoran::query()->create(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => 'spp', 'cakupan' => 'global', 'format_nomor' => '{URUT}/SPP/{TAHUN}',
            'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'otorisasi']);
    }

    private function aksi(int $id, string $aksi, User $user, array $data = [])
    {
        return $this->kirim('POST', "/penatausahaan/spp/$id/aksi/$aksi", $data, $user);
    }

    public function test_header_per_jenis(): void
    {
        $this->kirim('POST', '/penatausahaan/spp', $this->header(), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Belum ada jadwal DPA aktif pada TA ini. SPP dibuat atas DPA aktif (menu Penjadwalan → Jadwal).');
        $this->siapSpd();

        $this->kirim('POST', '/penatausahaan/spp', $this->header(['id_spd' => $this->spdDraft]), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'SPD acuan harus SPD SKPD ini yang sudah diotorisasi BUD (dan belum dibatalkan).');
        $this->kirim('POST', '/penatausahaan/spp', $this->header(['tanggal_spp' => '2026-01-03']), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal SPP tidak boleh sebelum tanggal otorisasi SPD acuan (05-01-2026).');
        $this->kirim('POST', '/penatausahaan/spp', $this->header(['tanggal_spp' => '2025-12-31']), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal SPP harus dalam TA 2026.');
        $this->kirim('POST', '/penatausahaan/spp', $this->header(['id_pihak_ketiga' => null]), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Pihak ketiga wajib diisi untuk SPP LS.');
        $this->kirim('POST', '/penatausahaan/spp', $this->header(['id_unit' => $this->unitB]), $this->bendaharaA)->assertUnprocessable();
        $this->kirim('POST', '/penatausahaan/spp', $this->header(), $this->ppkA)->assertForbidden();

        // UP: rekening aktif & besaran UP
        $up = $this->header(['jenis' => 'UP', 'id_pihak_ketiga' => null, 'nilai_spp' => 100000000, 'uraian' => 'UP 2026']);
        $this->kirim('POST', '/penatausahaan/spp', $up, $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Unit ini belum memiliki rekening bendahara aktif (menu Data Penatausahaan → Rekening SKPD).');
        $this->rekeningDanUp();
        $this->kirim('POST', '/penatausahaan/spp', ['nilai_spp' => 100000001] + $up, $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Σ SPP UP (Rp 100.000.001,00) melebihi besaran UP Rp 100.000.000,00.');
        $idUp = $this->kirim('POST', '/penatausahaan/spp', $up, $this->bendaharaA)->assertCreated()->json('id');
        $this->assertDatabaseHas('spp', ['id' => $idUp, 'nilai_spp' => 100000000, 'id_pihak_ketiga' => null, 'status' => 'draft']);
        $this->kirim('POST', '/penatausahaan/spp', ['nilai_spp' => 1] + $up, $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Σ SPP UP (Rp 100.000.001,00) melebihi besaran UP Rp 100.000.000,00 (SPP UP lain Rp 100.000.000,00).');

        // unit & jenis terkunci saat ubah
        $this->kirim('PUT', "/penatausahaan/spp/$idUp", ['jenis' => 'LS_GAJI', 'id_unit' => $this->unitB, 'nilai_spp' => 90000000] + $up, $this->bendaharaA)->assertOk();
        $this->assertDatabaseHas('spp', ['id' => $idUp, 'jenis' => 'UP', 'id_unit' => $this->unitA, 'nilai_spp' => 90000000]);

        // LS barang/jasa dengan kontrak: pihak ketiga mengikuti kontrak
        $pkLain = DB::table('pihak_ketiga')->insertGetId(['jenis' => 'rekanan', 'nama' => 'CV Lain', 'active' => true]);
        $kontrak = DB::table('kontrak')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0001'],
            'id_pihak_ketiga' => $pkLain, 'nomor_kontrak' => 'K-01', 'tanggal_kontrak' => '2026-01-10', 'nilai_kontrak' => 300000, 'status' => 'aktif']);
        $this->kirim('POST', '/penatausahaan/spp', $this->header(['id_kontrak' => $kontrak]), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Pihak ketiga harus sama dengan pihak ketiga kontrak (CV Lain).');
        $ls = $this->buatSpp(['id_kontrak' => $kontrak, 'id_pihak_ketiga' => null]);
        $this->assertDatabaseHas('spp', ['id' => $ls, 'id_pihak_ketiga' => $pkLain, 'id_kontrak' => $kontrak, 'id_rekening_skpd' => null]);

        // GU: mengikuti SPJ disahkan, rincian disalin; satu SPJ satu SPP GU
        $spj = DB::table('spj')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'UP_GU', 'nomor_spj' => 'SPJ-1',
            'periode_awal' => '2026-02-01', 'periode_akhir' => '2026-02-28', 'total_spj' => 75000, 'status' => 'disahkan_ppk', 'tanggal_pengesahan' => '2026-03-01']);
        foreach ([50000, 25000] as $i => $n) {
            DB::table('spj_rincian')->insert(['id_spj' => $spj, 'id_dpa_rincian' => $this->dpaRincian, 'id_akun' => $this->akun, 'id_rincian_akar' => $this->rincian,
                'tanggal_bukti' => '2026-02-15', 'nomor_bukti' => "BKT-$i", 'uraian' => 'Honor', 'nilai' => $n]);
        }
        $gu = $this->header(['jenis' => 'GU', 'id_pihak_ketiga' => null, 'id_spj' => $spj, 'tanggal_spp' => '2026-03-02', 'uraian' => 'GU Maret']);
        $this->kirim('GET', "/penatausahaan/spp/opsi-spj?filter[unit]={$this->unitA}", user: $this->bendaharaA)->assertJsonPath('results.0.id', $spj);
        $idGu = $this->kirim('POST', '/penatausahaan/spp', $gu, $this->bendaharaA)->assertCreated()->json('id');
        $this->assertDatabaseHas('spp', ['id' => $idGu, 'nilai_spp' => 75000]);
        $this->assertDatabaseHas('spp_rincian', ['id_spp' => $idGu, 'id_dpa_rincian' => $this->dpaRincian, 'nilai' => 75000, 'uraian' => 'Penggantian 2 bukti SPJ']);
        $this->kirim('POST', '/penatausahaan/spp', $gu, $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'SPJ acuan harus SPJ UP/GU unit ini yang sudah disahkan PPK-SKPD dan belum dipakai SPP GU lain.');
        $this->kirim('GET', "/penatausahaan/spp/opsi-spj?filter[unit]={$this->unitA}", user: $this->bendaharaA)->assertJsonCount(0, 'results');
        $this->kirim('GET', "/penatausahaan/spp/opsi-spd?filter[unit]={$this->unitA}", user: $this->bendaharaA)
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.text', '001/SPD/2026 (05-01-2026)');

        // hapus hanya draft tanpa nomor; cakupan unit
        $this->kirim('GET', "/penatausahaan/spp/$idGu", user: $this->bendaharaB)->assertNotFound();
        $this->kirim('DELETE', "/penatausahaan/spp/$idGu", user: $this->bendaharaA)->assertOk();
        $this->assertSoftDeleted('spp', ['id' => $idGu]);
    }

    public function test_rincian_potongan_dan_alur_ls(): void
    {
        $this->siapSpd();
        $this->penomoran();
        $id = $this->buatSpp();

        // rincian: dibatasi sisa SPD (Rp 500.000) & sisa pagu
        $baris = fn ($nilai) => ['baris' => [['id_dpa_rincian' => $this->dpaRincian, 'nilai' => $nilai, 'uraian' => 'Honor narasumber']]];
        $this->kirim('PUT', "/penatausahaan/spp/$id/rincian", $baris('500000.01'), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', '1.01.02.2.01.0001 · 5.1.02.01.01.0026 Narasumber: nilai Rp 500.000,01 melebihi sisa SPD Rp 500.000,00 (SPD kumulatif Rp 500.000,00).');
        $this->kirim('PUT', "/penatausahaan/spp/$id/rincian", ['baris' => [['id_dpa_rincian' => 999999, 'nilai' => 1]]], $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Rincian DPA #999999 tidak tersedia pada DPA aktif unit ini.');
        $this->kirim('PUT', "/penatausahaan/spp/$id/rincian", $baris(400000), $this->bendaharaA)->assertOk();
        $this->assertDatabaseHas('spp', ['id' => $id, 'nilai_spp' => 400000]);
        $this->assertDatabaseHas('spp_rincian', ['id_spp' => $id, 'id_rincian_akar' => $this->rincian, 'id_akun' => $this->akun, 'nilai' => 400000]);

        // potongan: akun utang PFK, Σ < nilai SPP
        $pot = fn ($akun, $nilai) => ['baris' => [['jenis_pajak' => 'PPh21', 'id_akun_potongan' => $akun, 'nilai' => $nilai, 'kode_billing' => '123456789012345']]];
        $this->kirim('PUT', "/penatausahaan/spp/$id/potongan", $pot($this->akun, 8000), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Akun potongan harus akun utang PFK (kode 2.1.01…) level 6 pada TA ini.');
        $pfk = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '2.1.01.01.01.0004', 'nama_akun' => 'Utang PPh 21', 'level' => 6]);
        $this->kirim('PUT', "/penatausahaan/spp/$id/potongan", $pot($pfk, 400000), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Σ potongan (Rp 400.000,00) harus lebih kecil dari nilai SPP (Rp 400.000,00).');
        $this->kirim('PUT', "/penatausahaan/spp/$id/potongan", $pot($pfk, 8000), $this->bendaharaA)->assertOk();

        $this->halaman("/penatausahaan/spp/$id/rincian", $this->bendaharaA)->assertOk()
            ->assertSee('id="spp_tambah_rincian"', false)->assertSee('modal_pilih_rincian_dpa', false)->assertSee('id="spp_lolos"', false)
            ->assertSee('Utang PPh 21')->assertSee('392.000,00');

        // alur: ajukan (bendahara) → tolak (PPK) → perbaiki → ajukan → verifikasi → setujui (nomor)
        $this->aksi($id, 'ajukan', $this->ppkA)->assertUnprocessable()->assertJsonPath('message', 'Anda tidak memiliki hak untuk aksi "ajukan".');
        $this->aksi($id, 'ajukan', $this->bendaharaA)->assertOk();
        $this->assertDatabaseHas('spp', ['id' => $id, 'status' => 'diajukan', 'nomor_spp' => null]);
        $this->kirim('PUT', "/penatausahaan/spp/$id/rincian", $baris(300000), $this->bendaharaA)->assertUnprocessable();
        $this->aksi($id, 'verifikasi', $this->bendaharaA)->assertUnprocessable();
        $this->aksi($id, 'tolak', $this->ppkA)->assertUnprocessable();
        $this->aksi($id, 'tolak', $this->ppkA, ['alasan' => 'Kode billing salah'])->assertOk();
        $this->assertDatabaseHas('spp', ['id' => $id, 'status' => 'ditolak', 'alasan_tolak' => 'Kode billing salah']);
        $this->kirim('PUT', "/penatausahaan/spp/$id/rincian", $baris(300000), $this->bendaharaA)->assertOk();
        $this->aksi($id, 'ajukan', $this->bendaharaA)->assertOk();
        $this->aksi($id, 'setujui', $this->ppkA)->assertUnprocessable(); // harus diverifikasi dulu
        $this->aksi($id, 'verifikasi', $this->ppkA)->assertOk();
        $this->aksi($id, 'setujui', $this->ppkA)->assertOk();
        $this->assertDatabaseHas('spp', ['id' => $id, 'status' => 'disetujui', 'nomor_spp' => '001/SPP/2026', 'nilai_spp' => 300000]);
        $this->assertSame(4, DB::table('approval_log')->where('dokumen_type', 'spp')->where('dokumen_id', $id)->where('langkah', '!=', 'tolak')->count());

        // SPP disetujui = outstanding: sisa SPD tinggal 200.000
        $posisi = app(SisaPaguService::class)->rincian($this->unitA, ['tahun' => self::TAHUN])->first();
        $this->assertSame(['300000.00', '200000.00'], [$posisi['outstanding'], $posisi['tersedia']]);
        $lain = $this->buatSpp(['uraian' => 'Kedua']);
        $this->kirim('PUT', "/penatausahaan/spp/$lain/rincian", $baris('200000.01'), $this->bendaharaA)->assertUnprocessable();
        $this->kirim('PUT', "/penatausahaan/spp/$lain/rincian", $baris(200000), $this->bendaharaA)->assertOk();

        // batal: ditolak bila sudah ber-SPM; setelah SPM dibatalkan boleh, nilai kembali ke sisa pagu
        $spm = DB::table('spm')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_spp' => $id, 'jenis' => 'LS_BARJAS',
            'tanggal_spm' => '2026-02-05', 'nilai_spm' => 300000, 'nilai_bersih' => 300000, 'status' => 'draft']);
        $this->aksi($id, 'batal', $this->pa, ['alasan' => 'Salah rekanan'])->assertUnprocessable()
            ->assertJsonPath('message', 'SPP sudah dibuatkan SPM; batalkan SPM-nya terlebih dahulu.');
        DB::table('spm')->where('id', $spm)->update(['status' => 'dibatalkan']);
        $this->aksi($id, 'batal', $this->pa, ['alasan' => 'Salah rekanan'])->assertOk();
        $posisi = app(SisaPaguService::class)->rincian($this->unitA, ['tahun' => self::TAHUN])->first();
        $this->assertSame('200000.00', $posisi['outstanding']);
    }

    public function test_tu_kontrak_dan_daftar_verifikasi(): void
    {
        $this->siapSpd();
        $this->rekeningDanUp();
        $this->penomoran();

        // TU: rincian dari DPA, dibayar ke rekening bendahara
        $tu = $this->buatSpp(['jenis' => 'TU', 'id_pihak_ketiga' => null, 'uraian' => 'TU kegiatan lapangan']);
        $this->assertNotNull(DB::table('spp')->where('id', $tu)->value('id_rekening_skpd'));
        $this->kirim('PUT', "/penatausahaan/spp/$tu/rincian", ['baris' => [['id_dpa_rincian' => $this->dpaRincian, 'nilai' => 100000]]], $this->bendaharaA)->assertOk();
        $this->kirim('PUT', "/penatausahaan/spp/$tu/potongan", ['baris' => []], $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Potongan pajak hanya untuk SPP LS.');

        // UP tidak dirinci
        $up = $this->buatSpp(['jenis' => 'UP', 'id_pihak_ketiga' => null, 'nilai_spp' => 1000000, 'uraian' => 'UP']);
        $this->kirim('PUT', "/penatausahaan/spp/$up/rincian", ['baris' => []], $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Rincian SPP UP tidak diisi manual.');
        $this->halaman("/penatausahaan/spp/$up/rincian", $this->bendaharaA)->assertOk()->assertSee('id="spp_up"', false)->assertSee('Bendahara Disdik');

        // kontrak: Σ SPP ≤ nilai kontrak
        $kontrak = DB::table('kontrak')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0001'],
            'id_pihak_ketiga' => $this->pihak, 'nomor_kontrak' => 'K-01', 'tanggal_kontrak' => '2026-01-10', 'nilai_kontrak' => 150000, 'status' => 'aktif']);
        $ls = $this->buatSpp(['id_kontrak' => $kontrak]);
        $this->kirim('PUT', "/penatausahaan/spp/$ls/rincian", ['baris' => [['id_dpa_rincian' => $this->dpaRincian, 'nilai' => 150001]]], $this->bendaharaA)->assertOk();
        $this->aksi($ls, 'ajukan', $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'SPP belum dapat diajukan: Σ SPP atas kontrak K-01 (Rp 150.001,00) melebihi nilai kontrak Rp 150.000,00.');
        $this->halaman("/penatausahaan/spp/$ls/rincian", $this->bendaharaA)->assertSee('id="spp_masalah"', false);

        // daftar & verifikasi
        $this->aksi($tu, 'ajukan', $this->bendaharaA)->assertOk();
        $this->halaman('/penatausahaan/spp/verifikasi', $this->ppkA)->assertOk()->assertSee('Verifikasi SPP');
        $this->halaman('/penatausahaan/spp/verifikasi', $this->bendaharaA)->assertForbidden();
        $this->kirim('GET', '/penatausahaan/spp/verifikasi/data?draw=1&start=0&length=10&filter[status]=menunggu', user: $this->ppkA)
            ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.id', $tu)->assertJsonPath('data.0.jenis_teks', 'TU');
        $this->kirim('GET', '/penatausahaan/spp/data?draw=1&start=0&length=10', user: $this->bendaharaA)->assertJsonPath('recordsTotal', 3);
        $this->kirim('GET', '/penatausahaan/spp/data?draw=1&start=0&length=10', user: $this->bendaharaB)->assertJsonPath('recordsTotal', 0);
        $this->halaman('/penatausahaan/spp', $this->bendaharaA)->assertOk()->assertSee('id="spp_info"', false)->assertDontSee('Verifikasi SPP', false);
        $this->halaman('/penatausahaan/spp', $this->ppkA)->assertOk()->assertSee('Verifikasi SPP', false)->assertDontSee('id="md_tambah"', false);
    }
}
