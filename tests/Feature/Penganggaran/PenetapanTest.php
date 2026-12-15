<?php

namespace Tests\Feature\Penganggaran;

use App\Models\Penganggaran\RkaPendapatan;
use App\Models\Penganggaran\SubKegBl;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Penjadwalan\Tahap;
use App\Models\User;
use App\Services\Penganggaran\PenetapanService;
use Illuminate\Support\Facades\DB;

/** Langkah 8f: Penetapan Anggaran. */
class PenetapanTest extends PenganggaranTestCase
{
    private User $verifikator;

    private int $id;

    private int $pendapatan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRka();
        DB::table('jadwal')->where('id', $this->jadwal)->update(['id_tahap' => Tahap::where('kode', 'MURNI')->value('id'), 'allow_rak' => true]);
        $this->verifikator = $this->userUnit('tapd', $this->unitB);

        // sub kegiatan: pagu 1.000.000, rincian 999.000 (sisa pagu = peringatan), RAK dibagi rata
        $this->id = $this->dokumen('1000000', ['DAU' => '999000']);
        $kel = $this->kelompok($this->id, 'subtitle', 'Rapat');
        $this->kirim('POST', "/penganggaran/rka-belanja/{$this->id}/rincian", $this->dataRincian($this->id, $kel))->assertCreated();
        $this->kirim('POST', "/penganggaran/rak/{$this->id}/bagi-rata")->assertOk();

        $akun = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '4.1.01.01.01.0001', 'nama_akun' => 'Pajak', 'level' => 6, 'jenis_akun' => 'pendapatan']);
        $this->pendapatan = $this->kirim('POST', '/penganggaran/rka-pendapatan', ['id_unit' => $this->unitA, 'id_akun' => $akun, 'uraian' => 'Pajak hotel', 'nilai' => 1500000])->assertCreated()->json('id');

        $this->kirim('POST', "/penganggaran/renja/{$this->id}/ajukan", user: $this->pa)->assertOk();
        $this->kirim('POST', "/penganggaran/rka-pendapatan/{$this->pendapatan}/ajukan", user: $this->pa)->assertOk();
    }

    private function halaman(string $uri, User $user)
    {
        return $this->actingAs($user)->withSession(['tahun_anggaran' => self::TAHUN])->get($uri);
    }

    private function validasi(string $jenis, int $id): void
    {
        foreach (['verifikasi', 'validasi'] as $aksi) {
            $this->kirim('POST', "/penganggaran/verifikasi/$jenis/$id/$aksi", user: $this->verifikator)->assertOk();
        }
    }

    public function test_alur_tetapkan_dan_kunci(): void
    {
        $url = "/penganggaran/penetapan/{$this->jadwal}";
        $this->halaman("/penganggaran/penetapan?jadwal={$this->jadwal}", $this->verifikator)->assertOk()
            ->assertSee('Ringkasan APBD')->assertSee('status Diajukan: belum divalidasi TAPD')->assertSee('sisa pagu indikatif Rp 1.000,00 tidak teralokasi')
            ->assertSee('id="pn_tetapkan" disabled', false);

        // jadwal harus ditutup
        $this->kirim('POST', "$url/tetapkan", user: $this->verifikator)->assertUnprocessable()
            ->assertJsonPath('message', 'Jadwal harus berstatus Ditutup (saat ini Aktif). Tutup jadwal di menu Penjadwalan agar tidak ada perubahan input.');
        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'ditutup']);
        $this->kirim('POST', "$url/tetapkan", user: $this->verifikator)->assertUnprocessable()
            ->assertJsonPath('message', 'Anggaran belum dapat ditetapkan: 2 dokumen bermasalah (lihat daftar Pemeriksaan).');

        // verifikasi tetap berjalan setelah jadwal ditutup
        $this->validasi('sub_keg_bl', $this->id);
        $this->validasi('rka_pendapatan', $this->pendapatan);
        $this->halaman("/penganggaran/penetapan?jadwal={$this->jadwal}", $this->verifikator)->assertDontSee('id="pn_tetapkan" disabled', false)
            ->assertSee('data-periksa="peringatan"', false)->assertDontSee('data-periksa="masalah"', false);
        $this->kirim('POST', "$url/tetapkan", user: $this->verifikator)->assertOk()->assertJsonPath('message', '2 dokumen ditetapkan.');
        $this->assertSame(['ditetapkan', 'ditetapkan'], [SubKegBl::find($this->id)->status, RkaPendapatan::find($this->pendapatan)->status]);
        $this->assertSame('tetapkan', SubKegBl::find($this->id)->approvalLogs->last()->langkah);
        $this->kirim('POST', "$url/tetapkan", user: $this->verifikator)->assertUnprocessable()
            ->assertJsonPath('message', 'Tidak ada dokumen berstatus divalidasi untuk ditetapkan.');

        // RAK terkunci setelah ditetapkan
        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'aktif']);
        $this->kirim('POST', "/penganggaran/rak/{$this->id}/bagi-rata")->assertUnprocessable();
        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'ditutup']);

        // kunci: wajib dokumen penetapan
        $this->kirim('POST', "$url/kunci", user: $this->verifikator)->assertUnprocessable()
            ->assertJsonPath('message', 'Jadwal belum memiliki dokumen penetapan (Perda/Perkada). Catat dulu di menu Penjadwalan → Dokumen Penetapan.');
        DB::table('dokumen_penetapan')->insert(['id_jadwal' => $this->jadwal, 'jenis' => 'perda_apbd', 'nomor' => '1 Tahun 2026', 'tanggal' => '2026-12-20']);
        $this->kirim('POST', "$url/kunci", user: $this->verifikator)->assertOk()
            ->assertJsonPath('message', '2 dokumen dan jadwal dikunci. Jadwal kini dapat dijadikan DPA aktif di menu Penjadwalan.');
        $this->assertSame(['dikunci', 'dikunci', 'dikunci'], [SubKegBl::find($this->id)->status, RkaPendapatan::find($this->pendapatan)->status, Jadwal::find($this->jadwal)->status]);
        $this->halaman("/penganggaran/penetapan?jadwal={$this->jadwal}", $this->verifikator)->assertOk()
            ->assertSee('data-langkah="5" data-selesai="1"', false)->assertSee('Anggaran terkunci')->assertDontSee('id="pn_kunci"', false)->assertSee('Perda APBD No. 1 Tahun 2026');
        $this->kirim('POST', "$url/kunci", user: $this->verifikator)->assertUnprocessable();
    }

    public function test_pemeriksaan_dan_ringkasan(): void
    {
        $svc = app(PenetapanService::class);
        $pesan = fn () => collect($svc->periksa(Jadwal::find($this->jadwal))['masalah'])->mapWithKeys(fn ($p) => [$p['jenis'].'-'.$p['dokumen']->id => $p['pesan']])->all();

        $this->assertSame(['status Diajukan: belum divalidasi TAPD'], $pesan()["sub_keg_bl-{$this->id}"]);

        // RAK tidak sesuai, cache pagu rincian rusak, sumber dana berbeda
        DB::table('rak_rincian')->where('bulan', 12)->delete();
        DB::table('sub_keg_bl')->where('id', $this->id)->update(['pagu_rincian' => 900000, 'status' => 'divalidasi']);
        DB::table('sub_keg_bl_sumberdana')->where('id_sub_keg_bl', $this->id)->update(['nominal' => 990000]);
        $this->assertSame([
            'pagu rincian tersimpan (Rp 900.000,00) ≠ Σ rincian (Rp 999.000,00); simpan ulang salah satu rincian',
            'Σ sumber dana (Rp 990.000,00) ≠ Σ rincian (Rp 999.000,00)',
            'sumber dana DAU (Rp 990.000,00) ≠ Σ rincian yang memakainya (Rp 999.000,00)',
            'Σ RAK belum sama dengan total rincian pada 1 rincian',
        ], $pesan()["sub_keg_bl-{$this->id}"]);

        // sub kegiatan tanpa rincian
        $kosong = $this->buat('0002');
        $this->kirim('PUT', "/penganggaran/renja/$kosong/pagu", ['pagu_indikatif' => 500000], $this->tapd)->assertOk();
        $this->aturDana($kosong, ['DAU' => '500000']);
        $this->assertSame(['status Draft: belum divalidasi TAPD', 'belum ada rincian belanja'], $pesan()["sub_keg_bl-$kosong"]);

        // tahap Renja: cukup pagu indikatif & sumber dana
        DB::table('jadwal')->where('id', $this->jadwal)->update(['id_tahap' => Tahap::where('kode', 'RENJA')->value('id')]);
        $this->assertSame(['Σ sumber dana (Rp 990.000,00) ≠ pagu indikatif (Rp 1.000.000,00)'], $pesan()["sub_keg_bl-{$this->id}"]);
        $this->assertSame(['status Draft: belum divalidasi TAPD'], $pesan()["sub_keg_bl-$kosong"]);

        // ringkasan: belanja = pagu rincian (bila ada) selainnya pagu indikatif
        $total = $svc->ringkasan(Jadwal::find($this->jadwal))['total'];
        $this->assertSame(['1500000.00', '1400000.00', '100000.00', '100000.00'], [$total['pendapatan'], $total['belanja'], $total['surplus'], $total['silpa']]);
    }

    public function test_izin_dan_kunci_jadwal_dari_penjadwalan(): void
    {
        foreach ([$this->operator, $this->pa] as $u) {
            $this->halaman('/penganggaran/penetapan', $u)->assertForbidden();
            $this->kirim('POST', "/penganggaran/penetapan/{$this->jadwal}/tetapkan", user: $u)->assertForbidden();
        }
        $this->halaman('/penganggaran/penetapan', $this->verifikator)->assertOk()->assertSee('Renja 2026');

        // jadwal TA lain tidak dapat dipilih
        $lain = DB::table('jadwal')->insertGetId(['id_tahap' => Tahap::where('kode', 'MURNI')->value('id'), 'tahun_anggaran' => 2027, 'nama_jadwal' => 'Murni 2027',
            'waktu_mulai' => now(), 'waktu_selesai' => now()->addMonth(), 'status' => 'ditutup']);
        $this->halaman("/penganggaran/penetapan?jadwal=$lain", $this->verifikator)->assertNotFound();

        // menu Penjadwalan tidak dapat mengunci jadwal yang dokumennya belum dikunci
        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'ditutup']);
        $this->kirim('POST', "/penjadwalan/jadwal/{$this->jadwal}/status/kunci", [], $this->tapd)->assertUnprocessable()
            ->assertJsonPath('message', 'Jadwal ini memiliki dokumen anggaran yang belum dikunci. Kunci lewat menu Penganggaran → Penetapan Anggaran.');
    }
}
