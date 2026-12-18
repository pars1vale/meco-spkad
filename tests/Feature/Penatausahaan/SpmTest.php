<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Sistem\Penomoran;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Langkah 12c: antrian SPP siap SPM, PPK-SKPD menyiapkan, PA/KPA kirim ke BUD / kembalikan, batal (SPP kembali ke antrian). */
class SpmTest extends PenatausahaanTestCase
{
    private User $bendaharaA;

    private User $ppkA;

    private User $ppkB;

    private int $spp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bendaharaA = $this->userUnit('bendahara-pengeluaran', $this->unitA);
        $this->ppkA = $this->userUnit('ppk-skpd', $this->unitA);
        $this->ppkB = $this->userUnit('ppk-skpd', $this->unitB);
        $this->siapSpd();
        foreach (['spp' => '{URUT}/SPP/{TAHUN}', 'spm' => '{URUT}/SPM/{TAHUN}'] as $jenis => $format) {
            Penomoran::query()->create(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => $jenis, 'cakupan' => 'global', 'format_nomor' => $format,
                'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'ajukan']);
        }
        $this->spp = $this->sppDisetujui();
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

    private function buatSpm(?User $user = null, string $tanggal = '2026-02-03'): int
    {
        return $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $this->spp, 'tanggal_spm' => $tanggal], $user ?? $this->ppkA)->assertCreated()->json('id');
    }

    private function aksi(int $id, string $aksi, User $user, array $data = [])
    {
        return $this->kirim('POST', "/penatausahaan/spm/$id/aksi/$aksi", $data, $user);
    }

    public function test_antrian_dan_siapkan_spm(): void
    {
        // antrian: hanya SPP disetujui dalam cakupan unit; hanya PPK-SKPD yang menyiapkan
        $this->kirim('GET', '/penatausahaan/spm/opsi-spp', user: $this->ppkA)
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.text', '001/SPP/2026 · LS Barang & Jasa · '.DB::table('unit')->where('id', $this->unitA)->value('kode_unit').' · Rp 300.000,00');
        $this->kirim('GET', '/penatausahaan/spm/opsi-spp', user: $this->ppkB)->assertJsonCount(0, 'results');
        $this->kirim('GET', '/penatausahaan/spm/opsi-spp', user: $this->bendaharaA)->assertForbidden();
        $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $this->spp, 'tanggal_spm' => '2026-02-03'], $this->bendaharaA)->assertForbidden();
        $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $this->spp, 'tanggal_spm' => '2026-02-03'], $this->ppkB)->assertUnprocessable()
            ->assertJsonPath('message', 'SPP harus SPP yang sudah disetujui PPK-SKPD, dalam cakupan unit Anda, dan belum dibuatkan SPM.');

        $draft = $this->kirim('POST', '/penatausahaan/spp', ['id_unit' => $this->unitA, 'jenis' => 'LS_BARJAS', 'tanggal_spp' => '2026-02-01',
            'id_spd' => $this->spdSah, 'id_pihak_ketiga' => $this->pihak, 'uraian' => 'Belum disetujui'], $this->bendaharaA)->json('id');
        $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $draft, 'tanggal_spm' => '2026-02-03'], $this->ppkA)->assertUnprocessable();

        // tanggal
        $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $this->spp, 'tanggal_spm' => '2026-01-31'], $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal SPM tidak boleh sebelum tanggal SPP (01-02-2026).');
        $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $this->spp, 'tanggal_spm' => '2027-01-02'], $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal SPM harus dalam TA 2026.');

        // siapkan: nilai disalin dari SPP; satu SPP satu SPM aktif
        $id = $this->buatSpm();
        $this->assertDatabaseHas('spm', ['id' => $id, 'id_spp' => $this->spp, 'id_unit' => $this->unitA, 'jenis' => 'LS_BARJAS', 'tahun_anggaran' => self::TAHUN,
            'nilai_spm' => 300000, 'nilai_potongan' => 8000, 'nilai_bersih' => 292000, 'status' => 'draft', 'nomor_spm' => null]);
        $this->kirim('POST', '/penatausahaan/spm', ['id_spp' => $this->spp, 'tanggal_spm' => '2026-02-03'], $this->ppkA)->assertUnprocessable();
        $this->kirim('GET', '/penatausahaan/spm/opsi-spp', user: $this->ppkA)->assertJsonCount(0, 'results');

        // SPP ber-SPM aktif tidak dapat dibatalkan
        $this->kirim('POST', "/penatausahaan/spp/{$this->spp}/aksi/batal", ['alasan' => 'x'], $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', 'SPP sudah dibuatkan SPM; batalkan SPM-nya terlebih dahulu.');

        // ubah: hanya tanggal; SPP terkunci
        $this->kirim('PUT', "/penatausahaan/spm/$id", ['id_spp' => $draft, 'tanggal_spm' => '2026-02-04'], $this->ppkA)->assertOk();
        $this->assertDatabaseHas('spm', ['id' => $id, 'id_spp' => $this->spp, 'tanggal_spm' => '2026-02-04']);

        // halaman & daftar
        $this->halaman('/penatausahaan/spm', $this->ppkA)->assertOk()->assertSee('id="spm_antrian"', false)->assertSee('Tidak ada SPP disetujui yang menunggu SPM.');
        $this->halaman('/penatausahaan/spm', $this->pa)->assertOk()->assertSee('id="spm_info"', false)->assertDontSee('id="spm_antrian"', false);
        $this->halaman('/penatausahaan/spm', $this->bendaharaA)->assertOk();
        $this->kirim('GET', '/penatausahaan/spm/data?draw=1&start=0&length=10', user: $this->pa)
            ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.status_teks', 'Draft')
            ->assertJsonPath('data.0._aksi.kirim-bud', route('penatausahaan.spm.aksi', [$id, 'kirim-bud']));
        $this->kirim('GET', '/penatausahaan/spm/data?draw=1&start=0&length=10', user: $this->ppkB)->assertJsonPath('recordsTotal', 0);
        $this->kirim('GET', "/penatausahaan/spm/$id", user: $this->ppkB)->assertNotFound();
        $this->halaman("/penatausahaan/spm/$id/rincian", $this->pa)->assertOk()
            ->assertSee('id="spm_lolos"', false)->assertSee('id="spm_kirim-bud"', false)->assertSee('Utang PPh 21')->assertSee('292.000,00');
        $this->halaman("/penatausahaan/spp/{$this->spp}/rincian", $this->bendaharaA)->assertOk()->assertSee('id="spp_spm"', false);

        // hapus draft tanpa nomor → SPP kembali ke antrian
        $this->kirim('DELETE', "/penatausahaan/spm/$id", user: $this->ppkA)->assertOk();
        $this->assertSoftDeleted('spm', ['id' => $id]);
        $this->kirim('GET', '/penatausahaan/spm/opsi-spp', user: $this->ppkA)->assertJsonCount(1, 'results');
    }

    public function test_kembalikan_kirim_bud_dan_batal(): void
    {
        $id = $this->buatSpm();

        // kembalikan (PA/KPA, alasan wajib), tetap draft
        $this->aksi($id, 'kirim-bud', $this->ppkA)->assertUnprocessable()->assertJsonPath('message', 'Anda tidak memiliki hak untuk aksi "kirim-bud".');
        $this->aksi($id, 'kembalikan', $this->pa)->assertUnprocessable()->assertJsonPath('message', 'Alasan wajib diisi.');
        $this->aksi($id, 'kembalikan', $this->pa, ['alasan' => 'Tanggal SPM keliru'])->assertOk();
        $this->assertDatabaseHas('spm', ['id' => $id, 'status' => 'draft', 'alasan_tolak' => 'Tanggal SPM keliru']);
        $this->halaman("/penatausahaan/spm/$id/rincian", $this->ppkA)->assertSee('Dikembalikan PA/KPA: Tanggal SPM keliru');
        $this->kirim('PUT', "/penatausahaan/spm/$id", ['tanggal_spm' => '2026-02-05'], $this->ppkA)->assertOk();

        // aturan diperiksa ulang saat dikirim
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['active' => false]);
        $this->aksi($id, 'kirim-bud', $this->pa)->assertUnprocessable()
            ->assertJsonPath('message', 'SPM belum dapat dikirim ke BUD: Pihak ketiga penerima SPP tidak ditemukan atau sudah nonaktif.');
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['active' => true]);

        // kirim ke BUD: nomor resmi, catatan dikembalikan dihapus
        $this->aksi($id, 'kirim-bud', $this->pa)->assertOk();
        $this->assertDatabaseHas('spm', ['id' => $id, 'status' => 'diajukan_ke_bud', 'nomor_spm' => '001/SPM/2026', 'alasan_tolak' => null]);
        $this->assertSame(['kembalikan', 'kirim-bud'], DB::table('approval_log')->where('dokumen_type', 'spm')->where('dokumen_id', $id)->orderBy('id')->pluck('langkah')->all());
        $this->kirim('PUT', "/penatausahaan/spm/$id", ['tanggal_spm' => '2026-02-06'], $this->ppkA)->assertUnprocessable();
        $this->aksi($id, 'batal', $this->pa, ['alasan' => 'x'])->assertUnprocessable();
        $this->kirim('DELETE', "/penatausahaan/spm/$id", user: $this->ppkA)->assertUnprocessable();

        // ditolak BUD (langkah 12d) → batal → SPP kembali ke antrian & boleh dibuatkan SPM baru
        DB::table('spm')->where('id', $id)->update(['status' => 'ditolak', 'alasan_tolak' => 'Kode billing kedaluwarsa']);
        $this->aksi($id, 'batal', $this->ppkA, ['alasan' => 'Ditolak BUD, disusun ulang'])->assertOk();
        $this->assertDatabaseHas('spm', ['id' => $id, 'status' => 'dibatalkan', 'nomor_spm' => '001/SPM/2026']);
        $this->kirim('GET', '/penatausahaan/spm/opsi-spp', user: $this->ppkA)->assertJsonPath('results.0.id', $this->spp);
        $baru = $this->buatSpm();
        $this->assertSame(2, DB::table('spm')->where('id_spp', $this->spp)->count());

        // pemisahan tugas: pembuat SPM tidak boleh mengirimnya sendiri
        $this->aksi($baru, 'batal', $this->pa, ['alasan' => 'Uji pisah tugas'])->assertOk();
        $rangkap = $this->userUnit('ppk-skpd', $this->unitA);
        $rangkap->assignRole('pa-kpa');
        $ketiga = $this->buatSpm($rangkap);
        $this->aksi($ketiga, 'kirim-bud', $rangkap)->assertUnprocessable()
            ->assertJsonPath('message', 'Pemisahan tugas: Anda tidak dapat memproses dokumen yang Anda buat sendiri.');
        $this->aksi($ketiga, 'kirim-bud', $this->pa)->assertOk();
        $this->assertDatabaseHas('spm', ['id' => $ketiga, 'nomor_spm' => '002/SPM/2026']);
    }
}
