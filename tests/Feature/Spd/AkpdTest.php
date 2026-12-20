<?php

namespace Tests\Feature\Spd;

use App\Models\Spd\KebijakanSpd;
use App\Models\Spd\PenerbitanSpd;
use App\Models\Spd\PeriodeSpd;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Dpa\DpaTestCase;

/** Langkah 12i1–12i2: AKPD belanja — daftar SKPD, buka (RAK penetapan disalin), perbaikan grid; hak akses Kuasa BUD / BUD. */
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
}
