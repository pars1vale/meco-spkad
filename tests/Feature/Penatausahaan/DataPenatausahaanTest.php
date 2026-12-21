<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Dpa\DpaTestCase;

/** Langkah 11: Bank & RKUD, Rekening SKPD, Besaran UP, Pihak Ketiga (F12), Kontrak (F13). */
class DataPenatausahaanTest extends DpaTestCase
{
    private User $ppkA;

    private User $ppkB;

    private User $bendaharaA;

    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ppkA = $this->userUnit('ppk-skpd', $this->unitA);
        $this->ppkB = $this->userUnit('ppk-skpd', $this->unitB);
        $this->bendaharaA = $this->userUnit('bendahara-pengeluaran', $this->unitA);
        $this->bank = DB::table('bank')->insertGetId(['kode_bank' => '002', 'nama_bank' => 'Bank Papua']);
    }

    public function test_bank_dan_rkud(): void
    {
        foreach (['/penatausahaan/kas-daerah/bank', '/penatausahaan/kas-daerah/jenis-rkud', '/penatausahaan/kas-daerah/rkud'] as $uri) {
            $this->halaman($uri, $this->bud)->assertOk();
        }
        $this->halaman('/penatausahaan/kas-daerah/bank', $this->ppkA)->assertForbidden();

        $this->kirim('POST', '/penatausahaan/kas-daerah/bank', ['kode_bank' => ' 002 ', 'nama_bank' => 'Ganda'], $this->bud)->assertUnprocessable();
        $bri = $this->kirim('POST', '/penatausahaan/kas-daerah/bank', ['kode_bank' => 'bri', 'nama_bank' => 'BRI'], $this->bud)->assertCreated()->json('id');
        $this->assertSame('BRI', DB::table('bank')->where('id', $bri)->value('kode_bank'));
        $this->kirim('POST', '/penatausahaan/kas-daerah/bank', ['kode_bank' => 'X', 'nama_bank' => 'X'], $this->ppkA)->assertForbidden();

        // pilihan bank terbuka bagi pemakai form rekening/pihak ketiga
        $this->kirim('GET', '/penatausahaan/kas-daerah/bank/pilihan?q=papua', user: $this->ppkA)->assertOk()->assertJsonPath('results.0.text', '002 – Bank Papua');

        $jenis = $this->kirim('POST', '/penatausahaan/kas-daerah/jenis-rkud', ['kode_jenis_rkud' => 'utama', 'nama_jenis_rkud' => 'RKUD Utama'], $this->bud)->assertCreated()->json('id');
        $data = ['id_jenis_rkud' => $jenis, 'id_bank' => $this->bank, 'nama_rekening' => 'Kas Umum Daerah', 'nomor_rekening' => '0123 4567 89'];
        $this->kirim('POST', '/penatausahaan/kas-daerah/rkud', $data, $this->bud)->assertCreated();
        $this->assertDatabaseHas('rkud', ['nomor_rekening' => '0123456789']);
        $this->kirim('POST', '/penatausahaan/kas-daerah/rkud', $data, $this->bud)->assertUnprocessable()->assertJsonValidationErrors('nomor_rekening');

        $this->kirim('DELETE', "/penatausahaan/kas-daerah/bank/{$this->bank}", user: $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', '"002 – Bank Papua" tidak dapat dihapus karena masih dipakai oleh data lain.');
        $this->kirim('DELETE', "/penatausahaan/kas-daerah/bank/$bri", user: $this->bud)->assertOk();
    }

    public function test_rekening_skpd_dan_besaran_up(): void
    {
        $rek = fn (array $ubah = []) => $ubah + ['id_unit' => $this->unitA, 'id_bank' => $this->bank, 'no_rekening' => '111 222', 'nama_rekening' => 'Bendahara Disdik', 'is_active' => 1];
        $a = $this->kirim('POST', '/penatausahaan/rekening-skpd', $rek(), $this->bud)->assertCreated()->json('id');
        $this->kirim('POST', '/penatausahaan/rekening-skpd', $rek(['no_rekening' => '333']), $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', 'Unit ini sudah memiliki rekening bendahara pengeluaran aktif (111222). Nonaktifkan rekening tersebut terlebih dahulu.');
        // rekening bendahara penerimaan: aktif berdampingan dengan rekening pengeluaran (12g1), jenis terkunci
        $terima = $this->kirim('POST', '/penatausahaan/rekening-skpd', $rek(['no_rekening' => '777', 'jenis' => 'penerimaan']), $this->bud)->assertCreated()->json('id');
        $this->kirim('POST', '/penatausahaan/rekening-skpd', $rek(['no_rekening' => '778', 'jenis' => 'penerimaan']), $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', 'Unit ini sudah memiliki rekening bendahara penerimaan aktif (777). Nonaktifkan rekening tersebut terlebih dahulu.');
        $this->kirim('PUT', "/penatausahaan/rekening-skpd/$terima", $rek(['no_rekening' => '777', 'jenis' => 'pengeluaran']), $this->bud)->assertOk();
        $this->assertSame('penerimaan', DB::table('rekening_skpd')->where('id', $terima)->value('jenis'));
        $layanan = app(\App\Services\Penatausahaan\RekeningSkpdService::class);
        $this->assertSame($a, $layanan->aktif($this->unitA, self::TAHUN)->id);
        $this->assertSame($terima, $layanan->aktif($this->unitA, self::TAHUN, 'penerimaan')->id);
        DB::table('rekening_skpd')->where('id', $terima)->delete();
        $this->kirim('POST', '/penatausahaan/rekening-skpd', $rek(['id_unit' => $this->unitB]), $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', 'Nomor rekening 111222 sudah terdaftar untuk Dinas Pendidikan pada TA 2026.');
        $this->kirim('POST', '/penatausahaan/rekening-skpd', $rek(['no_rekening' => '333', 'is_active' => 0]), $this->bud)->assertCreated();
        $this->kirim('POST', '/penatausahaan/rekening-skpd', $rek(['id_unit' => $this->unitB, 'no_rekening' => '444']), $this->bud)->assertCreated();

        // cakupan: bendahara unit A hanya melihat rekening unit A, tidak boleh mengubah
        $this->kirim('GET', '/penatausahaan/rekening-skpd/data?draw=1&start=0&length=10', user: $this->bendaharaA)->assertOk()->assertJsonPath('recordsTotal', 2);
        $this->kirim('PUT', "/penatausahaan/rekening-skpd/$a", $rek(), $this->bendaharaA)->assertForbidden();

        // salin dari TA lalu: unit berkode sama pada TA aktif yang belum punya rekening
        $unitLama = DB::table('unit')->insertGetId(['tahun_anggaran' => self::TAHUN - 1, 'kode_unit' => '1.03.0.00.0.00.01.0000', 'nama_unit' => 'Dinas PU']);
        $unitBaru = DB::table('unit')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_unit' => '1.03.0.00.0.00.01.0000', 'nama_unit' => 'Dinas PU']);
        DB::table('rekening_skpd')->insert(['tahun_anggaran' => self::TAHUN - 1, 'id_unit' => $unitLama, 'id_bank' => $this->bank, 'no_rekening' => '555', 'nama_rekening' => 'Bendahara PU', 'is_active' => true]);
        $this->kirim('POST', '/penatausahaan/rekening-skpd/salin', user: $this->bud)->assertOk()->assertJsonPath('message', '1 rekening disalin.');
        $this->assertDatabaseHas('rekening_skpd', ['tahun_anggaran' => self::TAHUN, 'id_unit' => $unitBaru, 'no_rekening' => '555', 'is_active' => true]);

        // rekening yang dipakai SPP: nomor terkunci, status masih boleh diubah
        $pk = DB::table('pihak_ketiga')->insertGetId(['jenis' => 'rekanan', 'nama' => 'CV Maju']);
        DB::table('spp')->insert(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'UP', 'tanggal_spp' => '2026-01-10',
            'uraian' => 'UP', 'nilai_spp' => 50000000, 'id_rekening_skpd' => $a, 'status' => 'diajukan', 'id_pihak_ketiga' => $pk]);
        $this->kirim('PUT', "/penatausahaan/rekening-skpd/$a", $rek(['no_rekening' => '999']), $this->bud)->assertUnprocessable();
        $this->kirim('PUT', "/penatausahaan/rekening-skpd/$a", $rek(['is_active' => 0]), $this->bud)->assertOk();

        // besaran UP
        $up = fn (array $ubah = []) => $ubah + ['id_unit' => $this->unitA, 'besaran_up' => 100000000, 'besaran_up_kkpd' => 40000000];
        $this->kirim('POST', '/penatausahaan/besaran-up', $up(['besaran_up_kkpd' => 100000001]), $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', 'Besaran UP-KKPD tidak boleh melebihi besaran UP (KKPD adalah bagian dari UP).');
        $id = $this->kirim('POST', '/penatausahaan/besaran-up', $up(), $this->bud)->assertCreated()->json('id');
        $this->kirim('POST', '/penatausahaan/besaran-up', $up(), $this->bud)->assertUnprocessable();
        $this->kirim('GET', '/penatausahaan/besaran-up/data?draw=1&start=0&length=10', user: $this->bendaharaA)->assertOk()
            ->assertJsonPath('data.0.up_tunai', '60000000.00');
        // SPP UP Rp 50 jt sudah diajukan
        $this->kirim('PUT', "/penatausahaan/besaran-up/$id", $up(['besaran_up' => 49000000, 'besaran_up_kkpd' => 0]), $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', 'Besaran UP tidak boleh di bawah SPP UP yang sudah diajukan (Rp 50.000.000,00).');
        $this->kirim('DELETE', "/penatausahaan/besaran-up/$id", user: $this->bud)->assertUnprocessable();
        $this->kirim('PUT', "/penatausahaan/besaran-up/$id", $up(['besaran_up' => 50000000, 'besaran_up_kkpd' => 0]), $this->bud)->assertOk();
    }

    public function test_pihak_ketiga_npwp_terenkripsi_dan_rekening(): void
    {
        $data = fn (array $ubah = []) => $ubah + ['jenis' => 'rekanan', 'bentuk' => 'perorangan', 'kategori' => 'non_pns', 'nama' => 'CV Maju Jaya', 'npwp' => '01.234.567.8-901.000', 'alamat' => 'Wamena',
            'id_bank' => $this->bank, 'no_rekening' => '7788', 'nama_rekening' => 'CV Maju Jaya', 'active' => 1];
        $id = $this->kirim('POST', '/penatausahaan/pihak-ketiga', $data(), $this->bendaharaA)->assertCreated()->json('id');

        $mentah = DB::table('pihak_ketiga')->where('id', $id)->value('npwp');
        $this->assertNotSame('012345678901000', $mentah);
        $this->assertSame('012345678901000', decrypt($mentah, false));

        $this->kirim('GET', "/penatausahaan/pihak-ketiga/$id", user: $this->bendaharaA)->assertJsonPath('data.npwp', '012345678901000');
        $this->kirim('GET', "/penatausahaan/pihak-ketiga/$id", user: $this->ppkA)->assertJsonPath('data.npwp', '0123•••••••1000');
        $this->kirim('GET', '/penatausahaan/pihak-ketiga/data?draw=1&start=0&length=10', user: $this->ppkA)->assertJsonPath('data.0.npwp_samar', '0123•••••••1000');
        $this->kirim('POST', '/penatausahaan/pihak-ketiga', $data(), $this->ppkA)->assertForbidden();

        $this->kirim('POST', '/penatausahaan/pihak-ketiga', $data(['nama' => 'Lain', 'no_rekening' => null]), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Rekening bank diisi lengkap (bank, nomor, dan nama pemilik rekening) atau dikosongkan semua.');
        $this->kirim('POST', '/penatausahaan/pihak-ketiga', $data(['nama' => 'Lain']), $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'Rekening ini sudah terdaftar atas pihak ketiga "CV Maju Jaya".');
        $this->kirim('POST', '/penatausahaan/pihak-ketiga', $data(['nama' => 'Tanpa Rekening', 'npwp' => '123', 'id_bank' => null, 'no_rekening' => null, 'nama_rekening' => null]),
            $this->bendaharaA)->assertUnprocessable()->assertJsonValidationErrors('npwp');
        $nonaktif = $this->kirim('POST', '/penatausahaan/pihak-ketiga', $data(['nama' => 'Tanpa Rekening', 'npwp' => null, 'id_bank' => null, 'no_rekening' => null,
            'nama_rekening' => null, 'active' => 0]), $this->bendaharaA)->assertCreated()->json('id');

        // pilihan untuk kontrak/SPP hanya yang aktif
        $this->kirim('GET', '/penatausahaan/pihak-ketiga/opsi?filter[status]=1', user: $this->ppkA)->assertJsonCount(1, 'results');

        // hapus: hanya yang belum dipakai (pihak-ketiga.delete tidak dimiliki role standar)
        $admin = User::factory()->create();
        $admin->givePermissionTo(['pihak-ketiga.view', 'pihak-ketiga.delete']);
        DB::table('kontrak')->insert(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0001'], 'id_pihak_ketiga' => $id,
            'nomor_kontrak' => 'K-1', 'tanggal_kontrak' => '2026-02-01', 'nilai_kontrak' => 1000]);
        $this->kirim('DELETE', "/penatausahaan/pihak-ketiga/$id", user: $admin)->assertUnprocessable()
            ->assertJsonPath('message', '"CV Maju Jaya" sudah dipakai kontrak/SPP/SP2D dan tidak dapat dihapus. Nonaktifkan saja.');
        $this->kirim('DELETE', "/penatausahaan/pihak-ketiga/$nonaktif", user: $admin)->assertOk();
        $this->assertSoftDeleted('pihak_ketiga', ['id' => $nonaktif]);
    }

    public function test_pihak_ketiga_bentuk_dan_kategori(): void
    {
        $badan = ['jenis' => 'rekanan', 'bentuk' => 'badan_usaha', 'kategori' => 'pns', 'nama' => 'Diabaikan', 'nama_badan' => ' CV Sinar Baliem ',
            'nama_pic' => 'Yohanis Wenda', 'telepon' => '0812-4000-1234', 'nik' => '9102 0101 0101 0001', 'active' => 1];

        // badan usaha: nama PIC & telepon wajib
        $this->kirim('POST', '/penatausahaan/pihak-ketiga', ['nama_pic' => null, 'telepon' => null] + $badan, $this->bendaharaA)->assertUnprocessable()
            ->assertJsonValidationErrors(['nama_pic' => 'Nama PIC wajib diisi untuk badan usaha.', 'telepon' => 'Nomor telepon wajib diisi untuk badan usaha.']);
        $this->kirim('POST', '/penatausahaan/pihak-ketiga', ['nik' => '123'] + $badan, $this->bendaharaA)->assertUnprocessable()
            ->assertJsonValidationErrors(['nik' => 'NIK harus 16 digit angka.']);

        // nama tampilan = nama badan; kategori dipaksa non-PNS; NIK terenkripsi
        $id = $this->kirim('POST', '/penatausahaan/pihak-ketiga', $badan, $this->bendaharaA)->assertCreated()->json('id');
        $row = DB::table('pihak_ketiga')->find($id);
        $this->assertSame(['CV Sinar Baliem', 'CV Sinar Baliem', 'Yohanis Wenda', 'non_pns', '0812-4000-1234'],
            [$row->nama, $row->nama_badan, $row->nama_pic, $row->kategori, $row->telepon]);
        $this->assertSame('9102010101010001', decrypt($row->nik, false));
        $this->kirim('GET', "/penatausahaan/pihak-ketiga/$id", user: $this->ppkA)->assertJsonPath('data.nik', '9102••••••••0001');
        $this->kirim('GET', '/penatausahaan/pihak-ketiga/data?draw=1&start=0&length=10&filter[bentuk]=badan_usaha', user: $this->ppkA)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.nama_teks', 'CV Sinar Baliem · PIC: Yohanis Wenda')
            ->assertJsonPath('data.0.bentuk_teks', 'Badan Usaha · Non-PNS');

        // perorangan: kategori & nama wajib; nama badan / PIC dikosongkan; telepon & NIK opsional
        $orang = ['jenis' => 'pegawai', 'bentuk' => 'perorangan', 'nama_badan' => 'Sisa Isian', 'nama_pic' => 'Sisa', 'active' => 1];
        $this->kirim('POST', '/penatausahaan/pihak-ketiga', $orang, $this->bendaharaA)->assertUnprocessable()
            ->assertJsonValidationErrors(['kategori' => 'Kategori wajib dipilih untuk pihak ketiga perorangan.', 'nama' => 'Nama wajib diisi untuk pihak ketiga perorangan.']);
        $idOrang = $this->kirim('POST', '/penatausahaan/pihak-ketiga', ['kategori' => 'pns', 'nama' => 'Maria Kogoya'] + $orang, $this->bendaharaA)->assertCreated()->json('id');
        $this->assertSame(['Maria Kogoya', null, null, 'pns', null], array_values((array) DB::table('pihak_ketiga')->where('id', $idOrang)
            ->first(['nama', 'nama_badan', 'nama_pic', 'kategori', 'telepon'])));
        $this->kirim('GET', '/penatausahaan/pihak-ketiga/data?draw=1&start=0&length=10&filter[kategori]=pns', user: $this->ppkA)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.bentuk_teks', 'Perorangan · PNS');

        // ubah badan usaha → perorangan: kolom badan dikosongkan
        $this->kirim('PUT', "/penatausahaan/pihak-ketiga/$id", ['bentuk' => 'perorangan', 'kategori' => 'non_pns', 'nama' => 'Yohanis Wenda'] + $badan, $this->bendaharaA)->assertOk();
        $this->assertSame([null, null], array_values((array) DB::table('pihak_ketiga')->where('id', $id)->first(['nama_badan', 'nama_pic'])));

        // basis data menolak badan usaha tanpa PIC / ber-kategori PNS
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('pihak_ketiga')->insert(['jenis' => 'rekanan', 'bentuk' => 'badan_usaha', 'kategori' => 'pns', 'nama' => 'X', 'nama_badan' => 'X', 'nama_pic' => 'Y', 'telepon' => '1']);
    }

    public function test_kontrak_mengikuti_dpa_aktif(): void
    {
        $pk = DB::table('pihak_ketiga')->insertGetId(['jenis' => 'rekanan', 'nama' => 'CV Maju', 'active' => true]);
        $pkNonaktif = DB::table('pihak_ketiga')->insertGetId(['jenis' => 'rekanan', 'nama' => 'CV Tidur', 'active' => false]);
        $data = fn (array $ubah = []) => $ubah + ['id_unit' => $this->unitA, 'id_sub_kegiatan' => $this->sub['0001'], 'id_pihak_ketiga' => $pk,
            'nomor_kontrak' => '027/01/2026', 'tanggal_kontrak' => '2026-02-01', 'tanggal_mulai' => '2026-02-02', 'tanggal_selesai' => '2026-05-31',
            'nilai_kontrak' => 600000, 'status' => 'aktif'];

        $this->kirim('POST', '/penatausahaan/kontrak', $data(), $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Belum ada jadwal DPA aktif pada TA ini. Kontrak dicatat atas sub kegiatan DPA aktif (menu Penjadwalan → Jadwal).');

        $this->dpaAktif();

        $this->kirim('GET', "/penatausahaan/kontrak/sub-kegiatan?filter[unit]={$this->unitA}", user: $this->ppkA)->assertOk()
            ->assertJsonPath('results.0.id', $this->sub['0001'])->assertJsonPath('results.0.text', '1.01.02.2.01.0001 Sub 0001 (DPA Rp 999.000)');
        $this->kirim('GET', "/penatausahaan/kontrak/sub-kegiatan?filter[unit]={$this->unitA}", user: $this->ppkB)->assertJsonCount(0, 'results');

        $this->kirim('POST', '/penatausahaan/kontrak', $data(['id_sub_kegiatan' => $this->sub['0002']]), $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Sub kegiatan ini tidak ada di DPA belanja unit yang disahkan pada jadwal "Renja 2026".');
        $this->kirim('POST', '/penatausahaan/kontrak', $data(['id_pihak_ketiga' => $pkNonaktif]), $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Pihak ketiga tidak ditemukan atau sudah nonaktif.');
        $this->kirim('POST', '/penatausahaan/kontrak', $data(['tanggal_selesai' => '2026-01-01']), $this->ppkA)->assertUnprocessable();
        $this->kirim('POST', '/penatausahaan/kontrak', $data(['id_unit' => $this->unitB]), $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');

        $id = $this->kirim('POST', '/penatausahaan/kontrak', $data(), $this->ppkA)->assertCreated()->json('id');
        $this->kirim('POST', '/penatausahaan/kontrak', $data(), $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Nomor kontrak 027/01/2026 sudah dipakai unit ini pada TA 2026.');
        $this->kirim('POST', '/penatausahaan/kontrak', $data(['nomor_kontrak' => '028/01/2026', 'nilai_kontrak' => 399001]), $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Σ nilai kontrak sub kegiatan 1.01.02.2.01.0001 (Rp 999.001,00) melebihi anggaran DPA Rp 999.000,00 (kontrak lain Rp 600.000,00).');
        // kontrak putus tidak dihitung
        $this->kirim('POST', '/penatausahaan/kontrak', $data(['nomor_kontrak' => '029/01/2026', 'nilai_kontrak' => 900000, 'status' => 'putus']), $this->ppkA)->assertCreated();

        // cakupan unit
        $this->kirim('GET', "/penatausahaan/kontrak/$id", user: $this->ppkB)->assertNotFound();
        $this->kirim('GET', '/penatausahaan/kontrak/data?draw=1&start=0&length=10', user: $this->ppkA)->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('data.0.realisasi', '0.00')->assertJsonPath('data.0.sisa', '600000.00');

        // sudah dipakai SPP LS: pihak ketiga terkunci, nilai ≥ SPP, tidak dapat dihapus
        DB::table('spp')->insert(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'LS_BARJAS', 'tanggal_spp' => '2026-03-01',
            'uraian' => 'Termin 1', 'nilai_spp' => 300000, 'id_pihak_ketiga' => $pk, 'id_kontrak' => $id, 'status' => 'diajukan']);
        $pkLain = DB::table('pihak_ketiga')->insertGetId(['jenis' => 'rekanan', 'nama' => 'CV Lain', 'active' => true]);
        $this->kirim('PUT', "/penatausahaan/kontrak/$id", $data(['id_pihak_ketiga' => $pkLain]), $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Kontrak ini sudah dipakai SPP: pihak ketiga tidak dapat diubah.');
        $this->kirim('PUT', "/penatausahaan/kontrak/$id", $data(['nilai_kontrak' => 299999]), $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Nilai kontrak tidak boleh di bawah SPP yang sudah merujuknya (Rp 300.000,00).');
        $this->kirim('PUT', "/penatausahaan/kontrak/$id", $data(['nilai_kontrak' => 650000, 'status' => 'selesai']), $this->ppkA)->assertOk();
        $this->assertDatabaseHas('kontrak', ['id' => $id, 'nilai_kontrak' => 650000, 'status' => 'selesai']);
    }

    public function test_menu_data_penatausahaan(): void
    {
        $this->halaman('/penatausahaan/besaran-up', $this->bud)->assertOk()->assertSee('Rekening Kas Umum Daerah')->assertDontSee('Kontrak</span>', false);
        $this->halaman('/penatausahaan/pihak-ketiga', $this->ppkA)->assertOk()->assertSee('Besaran UP');
        $this->halaman('/penatausahaan/kontrak', $this->ppkA)->assertOk()->assertSee('Sub kegiatan (DPA aktif)')->assertDontSee('Jenis RKUD');
        $this->halaman('/penatausahaan/rekening-skpd', $this->bud)->assertOk()->assertSee('Salin dari TA 2025');
        $this->halaman('/penatausahaan/rekening-skpd', $this->bendaharaA)->assertOk()->assertDontSee('Salin dari TA 2025');
        $this->halaman('/penatausahaan/besaran-up', $this->bendaharaA)->assertOk();
        $this->halaman('/penatausahaan/kontrak', $this->verifikator)->assertForbidden();
    }
}
