<?php

namespace Tests\Feature\Spd;

use App\Models\Spd\KebijakanSpd;
use App\Models\Spd\PenerbitanSpd;
use App\Models\Spd\PeriodeSpd;
use App\Models\Spd\Spd;
use App\Services\Spd\SpdService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Dpa\DpaTestCase;

/** Langkah 12i1–12i4: AKPD belanja (daftar, buka dari RAK, grid, kunci & validasi, SPD membaca AKPD tervalidasi) & AKPD pendapatan. */
class AkpdTest extends DpaTestCase
{
    public function test_daftar_dan_buka_akpd(): void
    {
        $kb = $this->userUnit('kuasa-bud', $this->unitB);
        $this->halaman('/spd/akpd', $kb)->assertOk()->assertSee('id="akpd_tanpa_jadwal"', false);

        $this->dpaAktif();
        $anggaran = (string) DB::table('dpa_rincian')->whereNotNull('id_rincian_asal')->sum('total_harga');
        $rakAwal = DB::table('rak_rincian')->orderBy('id')->get();
        // RAK penetapan kurang Rp 1.000 di bulan pertama yang terisi: harus tampak sebagai selisih dan ikut tersalin apa adanya
        DB::table('rak_rincian')->where('id', $rakAwal[0]->id)->decrement('nilai', 1000);

        $res = $this->halaman('/spd/akpd', $kb)->assertOk()->assertSee('Dinas Pendidikan')->assertSee('data-url="'.route('spd.akpd.buka', $this->unitA).'"', false);
        $b = $res->viewData('baris')->sole();
        $this->assertSame([$this->unitA, 'belum', number_format((float) $anggaran, 2, '.', ''), '1000.00', null],
            [$b['id_unit'], $b['status'], $b['anggaran'], $b['selisih_rak'], $b['akpd']]);
        $this->assertSame(1, $res->viewData('ringkas')['belum']);

        // hak akses: hanya Kuasa BUD / BUD (penyusun SPD & pimpinan hanya melihat)
        $this->halaman('/spd/akpd', $this->pa)->assertForbidden();
        $ps = $this->userUnit('penyusun-spd', $this->unitB);
        $this->halaman('/spd/akpd', $ps)->assertOk()->assertDontSee('spd/akpd/buka/', false);
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitA, user: $ps)->assertForbidden();

        // buka: dokumen lahir dibuka, RAK disalin, RAK sendiri tidak berubah
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitA, user: $kb)->assertOk()->assertJsonFragment(['message' => 'AKPD Dinas Pendidikan dibuka; RAK penetapan disalin. Masih ada selisih anggaran DPA − AKPD sebesar Rp 1.000,00 yang perlu diperbaiki.']);
        $akpd = DB::table('akpd')->sole();
        $this->assertSame(['dibuka', $this->unitA, $this->jadwal, 'belanja'], [$akpd->status, $akpd->id_unit, $akpd->id_jadwal, $akpd->jenis]);
        $this->assertSame(DB::table('rak_rincian')->where('nilai', '<>', 0)->count(), DB::table('akpd_rincian')->count());
        $this->assertSame(bcsub($anggaran, '1000', 2), bcadd((string) DB::table('akpd_rincian')->sum('nilai'), '0', 2));
        $this->assertSame($rakAwal->count(), DB::table('rak_rincian')->count());
        $this->assertDatabaseHas('approval_log', ['dokumen_type' => 'akpd', 'dokumen_id' => $akpd->id, 'langkah' => 'buka', 'status_ke' => 'dibuka']);

        $res = $this->halaman('/spd/akpd', $kb)->assertOk()->assertDontSee('spd/akpd/buka/', false);
        $b = $res->viewData('baris')->sole();
        $this->assertSame(['dibuka', '1000.00'], [$b['status'], $b['selisih_akpd']]);
        $this->assertCount(0, $this->halaman('/spd/akpd?status=belum', $kb)->viewData('baris'));
        $this->assertCount(1, $this->halaman('/spd/akpd?status=dibuka&q=pendidikan', $kb)->viewData('baris'));

        // tidak dapat dibuka dua kali; SKPD tanpa DPA belanja; sub unit
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitA, user: $this->bud)->assertStatus(422)->assertJsonFragment(['message' => 'AKPD Dinas Pendidikan pada jadwal ini sudah dibuka (status: Dibuka).']);
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitB, user: $kb)->assertStatus(422)->assertJsonFragment(['message' => 'SKPD ini belum punya DPA belanja yang disahkan pada jadwal DPA aktif.']);
        $sub = DB::table('unit')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_unit' => '1.01.0.00.0.00.01.0001', 'nama_unit' => 'UPTD', 'id_induk' => $this->unitA]);
        $this->kirim('POST', '/spd/akpd/buka/'.$sub, user: $kb)->assertStatus(422)->assertJsonFragment(['message' => 'AKPD dibuka per SKPD; sub unit ikut dalam AKPD SKPD induknya.']);
    }

    public function test_perbaikan_akpd(): void
    {
        $kb = $this->userUnit('kuasa-bud', $this->unitB);
        $this->dpaAktif();
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitA, user: $kb)->assertOk();
        $akpd = (int) DB::table('akpd')->value('id');
        $r = DB::table('dpa_rincian')->whereNotNull('id_rincian_asal')->sole();
        $total = bcadd((string) $r->total_harga, '0', 2);
        $bulanRak = DB::table('akpd_rincian')->count();
        $url = "/spd/akpd/$akpd/rincian";

        $res = $this->halaman($url, $kb)->assertOk()->assertSee('id="akpd_grid"', false)->assertSee('akpd-nilai', false);
        $this->assertSame([1, 1, 0, []], [$res->viewData('sub')->count(), $res->viewData('rincian')->count(),
            $res->viewData('masalah')['jumlah_rincian'], $res->viewData('masalah')['spd']]);
        $this->halaman('/spd/akpd', $kb)->assertSee('href="'.url($url).'"', false);

        // simpan: seluruh anggaran di Januari
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [1 => $total]]], $kb)->assertOk()->assertJsonFragment(['message' => 'AKPD 1 rincian disimpan.']);
        $this->assertSame([[1, $total]], DB::table('akpd_rincian')->get()->map(fn ($x) => [(int) $x->bulan, $x->nilai])->all());

        // aturan: Σ = anggaran, rincian milik AKPD, nilai ≥ 0, bulan 1–12
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [1 => 1000]]], $kb)->assertStatus(422)
            ->assertJsonFragment(['message' => sprintf('Jumlah AKPD tiap rincian harus sama dengan anggaran DPA: %s: AKPD Rp 1.000,00, anggaran Rp %s.', $r->uraian, number_format((float) $total, 2, ',', '.'))]);
        $this->kirim('PUT', $url, ['nilai' => [999999 => [1 => 1]]], $kb)->assertStatus(422)->assertJsonFragment(['message' => 'Rincian tidak termasuk DPA belanja SKPD pada AKPD ini.']);
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [1 => -5]]], $kb)->assertStatus(422);
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [13 => $total]]], $kb)->assertStatus(422)->assertJsonFragment(['message' => 'Bulan AKPD harus 1 sampai 12.']);

        // bagi rata kembali ke bulan pelaksanaan (sama dengan RAK hasil bagi rata fixture)
        $this->kirim('POST', "/spd/akpd/$akpd/bagi-rata", ['sub' => $this->id], $kb)->assertOk()->assertJsonFragment(['message' => '1 rincian dibagi rata ke bulan pelaksanaan.']);
        $this->assertSame($bulanRak, DB::table('akpd_rincian')->count());
        $this->assertSame($total, bcadd((string) DB::table('akpd_rincian')->sum('nilai'), '0', 2));
        $this->kirim('POST', "/spd/akpd/$akpd/bagi-rata", ['sub' => 999999], $kb)->assertStatus(422);

        // SPD triwulan I yang sudah diotorisasi Rp 500.000: AKPD kumulatif s.d. Maret tidak boleh di bawahnya
        $k = KebijakanSpd::query()->create(['tahun_anggaran' => self::TAHUN, 'id_periode_spd' => PeriodeSpd::where('nama_periode_spd', 'Triwulan')->value('id'),
            'id_penerbitan_spd' => PenerbitanSpd::where('nama_penerbitan_spd', 'Per Sub Kegiatan')->value('id')]);
        $spd = DB::table('spd')->insertGetId(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_kebijakan_spd' => $k->id, 'id_unit' => $this->unitA,
            'nomor_spd' => '001/SPD/2026', 'nomor_urut' => 1, 'tanggal_dibuat' => '2026-01-02', 'bulan_terbit' => 1, 'jenis_periode' => 'triwulan', 'urutan_periode' => 1,
            'periode_bulan_awal' => 1, 'periode_bulan_akhir' => 3, 'status' => 'diotorisasi_bud', 'tanggal_otorisasi' => '2026-01-05']);
        DB::table('spd_rincian')->insert(['id_spd' => $spd, 'level' => 'sub_kegiatan', 'id_sub_keg_bl' => $this->id, 'nilai' => 500000]);
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [12 => $total]]], $kb)->assertStatus(422)
            ->assertJsonFragment(['message' => 'AKPD tidak boleh lebih kecil dari SPD yang sudah terbit: 1.01.02.2.01.0001: SPD kumulatif s.d. Mar Rp 500.000,00 melebihi AKPD kumulatif Rp 0,00.']);
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [3 => 500000, 12 => bcsub($total, '500000', 2)]]], $kb)->assertOk();
        $bulanan = $this->halaman($url, $kb)->viewData('bulanan');
        $this->assertSame(['500000.00', '500000.00', null], [$bulanan[3]['kumulatif'], $bulanan[3]['spd'], $bulanan[2]['spd']]);

        // penyusun SPD hanya melihat; AKPD dikunci tidak dapat diubah
        $ps = $this->userUnit('penyusun-spd', $this->unitB);
        $this->halaman($url, $ps)->assertOk()->assertSee('id="akpd_baca"', false)->assertDontSee('class="form-control form-control-sm akpd-nilai"', false);
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [1 => $total]]], $ps)->assertForbidden();
        DB::table('akpd')->update(['status' => 'dikunci']);
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [1 => $total]]], $kb)->assertStatus(422)->assertJsonFragment(['message' => 'Dokumen berstatus "dikunci" tidak dapat diubah.']);
        $this->halaman($url, $kb)->assertOk()->assertSee('id="akpd_baca"', false);
    }

    public function test_kunci_validasi_dan_spd_memakai_akpd(): void
    {
        $kb = $this->userUnit('kuasa-bud', $this->unitB);
        $this->dpaAktif();
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitA, user: $kb)->assertOk();
        $akpd = (int) DB::table('akpd')->value('id');
        $r = DB::table('dpa_rincian')->whereNotNull('id_rincian_asal')->sole();
        $total = bcadd((string) $r->total_harga, '0', 2);
        $aksi = fn (string $a, array $d = [], $u = null) => $this->kirim('POST', "/spd/akpd/$akpd/aksi/$a", $d, $u ?? $kb);
        $status = fn () => DB::table('akpd')->value('status');

        // SPD draft triwulan I: sebelum AKPD divalidasi batasnya RAK penetapan
        $k = KebijakanSpd::query()->create(['tahun_anggaran' => self::TAHUN, 'id_periode_spd' => PeriodeSpd::where('nama_periode_spd', 'Triwulan')->value('id'),
            'id_penerbitan_spd' => PenerbitanSpd::where('nama_penerbitan_spd', 'Per Sub Kegiatan')->value('id')]);
        $spd = Spd::query()->forceCreate(['id_jadwal' => $this->jadwal, 'tahun_anggaran' => self::TAHUN, 'id_kebijakan_spd' => $k->id, 'id_unit' => $this->unitA,
            'tanggal_dibuat' => '2026-01-02', 'bulan_terbit' => 1, 'jenis_periode' => 'triwulan', 'urutan_periode' => 1, 'periode_bulan_awal' => 1,
            'periode_bulan_akhir' => 3, 'status' => 'draft']);
        $rakTw1 = bcadd((string) DB::table('rak_rincian')->where('bulan', '<=', 3)->sum('nilai'), '0', 2);
        $tabel = fn () => app(SpdService::class)->rincianTabel($spd->fresh());
        $this->assertSame(['RAK', $rakTw1], [$tabel()['sumber'], $tabel()['total']['rak']]);

        // kunci menuntut Σ AKPD = anggaran
        DB::table('akpd_rincian')->where('id', DB::table('akpd_rincian')->min('id'))->decrement('nilai', 1);
        $aksi('kunci')->assertStatus(422)->assertJsonFragment(['message' => 'Masih ada 1 rincian yang Σ AKPD belum sama dengan anggaran DPA.']);
        $this->kirim('PUT', "/spd/akpd/$akpd/rincian", ['nilai' => [$r->id => [1 => $total]]], $kb)->assertOk();
        $aksi('kunci')->assertOk()->assertJsonFragment(['message' => 'AKPD dikunci.']);
        $this->assertSame('dikunci', $status());
        $this->halaman("/spd/akpd/$akpd/rincian", $kb)->assertSee('data-aksi="buka-ulang"', false)->assertDontSee('data-aksi="validasi"', false);

        // validasi hanya BUD; buka ulang wajib alasan
        $aksi('validasi')->assertStatus(422)->assertJsonFragment(['message' => 'Anda tidak memiliki hak untuk aksi "validasi".']);
        $aksi('buka-ulang')->assertStatus(422)->assertJsonFragment(['message' => 'Alasan wajib diisi.']);
        $aksi('buka-ulang', ['alasan' => 'Revisi bulan Juli'])->assertOk();
        $this->assertSame(['dibuka', 'Revisi bulan Juli'], [$status(), DB::table('akpd')->value('alasan')]);
        $aksi('kunci')->assertOk();
        $this->halaman("/spd/akpd/$akpd/rincian", $this->bud)->assertSee('data-aksi="validasi"', false);
        $aksi('validasi', u: $this->bud)->assertOk()->assertJsonFragment(['message' => 'AKPD divalidasi; SPD SKPD ini kini memakai AKPD sebagai batas anggaran kas.']);
        $this->assertSame('divalidasi', $status());
        $this->assertDatabaseHas('approval_log', ['dokumen_type' => 'akpd', 'dokumen_id' => $akpd, 'langkah' => 'validasi', 'status_dari' => 'dikunci', 'status_ke' => 'divalidasi']);

        // SPD kini memakai AKPD tervalidasi (seluruh anggaran di Januari)
        $this->assertSame(['AKPD', $total], [$tabel()['sumber'], $tabel()['total']['rak']]);
        $this->halaman("/spd/{$spd->id}/rincian", $this->bud)->assertOk()->assertSee('Batas (AKPD kumulatif − akumulasi)');
        $this->halaman("/spd/akpd/$akpd/rincian", $kb)->assertSee('id="akpd_dipakai_spd"', false);

        // rekap per bulan
        $rekap = $this->halaman('/spd/akpd?tampil=bulan', $kb)->assertOk()->assertSee('id="akpd_rekap_bulan"', false)->viewData('perBulan');
        $b = $rekap['baris']->sole();
        $this->assertSame(['AKPD', $total, '0.00', $total], [$b['sumber'], $b['bulan'][1], $b['bulan'][2], $b['jumlah']]);

        // batal validasi: SPD kembali ke RAK; kunci ditolak bila jadwal bukan lagi DPA aktif
        $aksi('batal-validasi', ['alasan' => 'Pergeseran'], $this->bud)->assertOk();
        $this->assertSame(['dibuka', 'RAK'], [$status(), $tabel()['sumber']]);
        DB::table('jadwal')->where('id', $this->jadwal)->update(['is_dpa_aktif' => false]);
        $aksi('kunci')->assertStatus(422)->assertJsonFragment(['message' => 'Jadwal AKPD ini bukan lagi jadwal DPA aktif. Buka AKPD pada jadwal DPA aktif.']);
    }

    public function test_akpd_pendapatan(): void
    {
        $kb = $this->userUnit('kuasa-bud', $this->unitB);
        $this->dpaAktif();
        $res = $this->halaman('/spd/akpd?jenis=pendapatan', $kb)->assertOk()->assertSee('id="akpd_jenis"', false)->assertDontSee('RAK Penetapan');
        $b = $res->viewData('baris')->sole();
        $this->assertSame([$this->unitA, '1500000.00', 'belum'], [$b['id_unit'], $b['anggaran'], $b['status']]);
        $this->assertSame([$this->unitA], $this->halaman('/spd/akpd', $kb)->viewData('baris')->pluck('id_unit')->all());

        // buka: nilai awal dibagi rata Januari–Desember; AKPD belanja SKPD yang sama tetap belum dibuka
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitA.'?jenis=pendapatan', user: $kb)->assertOk()
            ->assertJsonFragment(['message' => 'AKPD pendapatan Dinas Pendidikan dibuka; nilai awal dibagi rata Januari–Desember.']);
        $akpd = (int) DB::table('akpd')->where('jenis', 'pendapatan')->value('id');
        $this->assertSame(array_fill(1, 12, '125000.00'), DB::table('akpd_rincian')->where('id_akpd', $akpd)->orderBy('bulan')->pluck('nilai', 'bulan')->all());
        $this->assertSame('belum', $this->halaman('/spd/akpd', $kb)->viewData('baris')->sole()['status']);
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitA.'?jenis=pendapatan', user: $kb)->assertStatus(422)
            ->assertJsonFragment(['message' => 'AKPD pendapatan Dinas Pendidikan pada jadwal ini sudah dibuka (status: Dibuka).']);
        $this->kirim('POST', '/spd/akpd/buka/'.$this->unitB.'?jenis=pendapatan', user: $kb)->assertStatus(422)
            ->assertJsonFragment(['message' => 'SKPD ini belum punya DPA pendapatan yang disahkan pada jadwal DPA aktif.']);

        // grid: seluruh rekening tanpa sub kegiatan
        $url = "/spd/akpd/$akpd/rincian";
        $hal = $this->halaman($url, $kb)->assertOk()->assertSee('AKPD Pendapatan – Dinas Pendidikan')->assertSee('Realisasi (STS diterima)')
            ->assertDontSee('id="akpd_sub"', false)->assertDontSee('id="akpd_ke_rak"', false);
        $r = $hal->viewData('rincian')->sole();
        $this->assertSame(['4.1.01.01.01.0001', '1500000.00'], [$r->kode_akun, $r->total_harga]);
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [1 => 1000000, 7 => 400000]]], $kb)->assertStatus(422)
            ->assertJsonFragment(['message' => 'Jumlah AKPD tiap rincian harus sama dengan anggaran DPA: Pajak hotel: AKPD Rp 1.400.000,00, anggaran Rp 1.500.000,00.']);
        $this->kirim('PUT', $url, ['nilai' => [$r->id => [1 => 1000000, 7 => 500000]]], $kb)->assertOk();
        $this->assertSame([1 => '1000000.00', 7 => '500000.00'], DB::table('akpd_rincian')->where('id_akpd', $akpd)->orderBy('bulan')->pluck('nilai', 'bulan')->all());
        $this->kirim('POST', "/spd/akpd/$akpd/bagi-rata", [], $kb)->assertOk()->assertJsonFragment(['message' => '1 rincian dibagi rata ke bulan pelaksanaan.']);
        $this->assertSame(12, DB::table('akpd_rincian')->where('id_akpd', $akpd)->count());

        // posisi per bulan: realisasi dari STS pendapatan diterima BUD menurut bulan tanggal terima
        $bank = DB::table('bank')->insertGetId(['kode_bank' => '002', 'nama_bank' => 'Bank Papua']);
        $jr = DB::table('jenis_rkud')->insertGetId(['kode_jenis_rkud' => 'UTAMA', 'nama_jenis_rkud' => 'RKUD Utama']);
        $rkud = DB::table('rkud')->insertGetId(['id_jenis_rkud' => $jr, 'id_bank' => $bank, 'nama_rekening' => 'Kas Daerah', 'nomor_rekening' => '1']);
        foreach (['diterima_bud' => 600000, 'diajukan' => 200000] as $st => $nilai) {
            $sts = DB::table('sts')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'PENDAPATAN', 'tanggal_sts' => '2026-03-10',
                'id_rkud' => $rkud, 'uraian' => 'Setor', 'total' => $nilai, 'status' => $st, 'tanggal_terima' => $st === 'diterima_bud' ? '2026-03-11' : null]);
            DB::table('sts_rincian')->insert(['id_sts' => $sts, 'id_dpa_rincian' => $r->id, 'id_akun' => DB::table('akun')->where('kode_akun', '4.1.01.01.01.0001')->value('id'), 'nilai' => $nilai]);
        }
        $bulanan = $this->halaman($url, $kb)->viewData('bulanan');
        $this->assertSame(['0.00', '600000.00', '600000.00', '375000.00', null], [$bulanan[2]['realisasi'], $bulanan[3]['realisasi'], $bulanan[12]['realisasi_kumulatif'], $bulanan[3]['kumulatif'], $bulanan[3]['spd']]);

        // kunci & validasi; SPD belanja tetap memakai RAK
        $this->kirim('POST', "/spd/akpd/$akpd/aksi/kunci", user: $kb)->assertOk();
        $this->kirim('POST', "/spd/akpd/$akpd/aksi/validasi", user: $this->bud)->assertOk();
        $this->assertSame('RAK', app(SpdService::class)->sumberKas($this->jadwal, $this->unitA));
        $rekap = $this->halaman('/spd/akpd?jenis=pendapatan&tampil=bulan', $kb)->assertOk()->viewData('perBulan')['baris']->sole();
        $this->assertSame(['AKPD', 'divalidasi', '125000.00', '1500000.00'], [$rekap['sumber'], $rekap['status'], $rekap['bulan'][1], $rekap['jumlah']]);
    }
}
