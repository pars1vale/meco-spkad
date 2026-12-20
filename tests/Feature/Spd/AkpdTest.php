<?php

namespace Tests\Feature\Spd;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Dpa\DpaTestCase;

/** Langkah 12i1: AKPD belanja — daftar SKPD & buka (RAK penetapan disalin), hak akses Kuasa BUD / BUD. */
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
}
