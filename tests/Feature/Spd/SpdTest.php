<?php

namespace Tests\Feature\Spd;

use App\Models\Sistem\Penomoran;
use App\Models\Spd\PenerbitanSpd;
use App\Models\Spd\PeriodeSpd;
use App\Models\Spd\Spd;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Dpa\DpaTestCase;

/** Langkah 10: kebijakan SPD, SPD per SKPD-periode, batas RAK kumulatif, ajukan → otorisasi (nomor) → kunci, batal. */
class SpdTest extends DpaTestCase
{
    private User $penyusun;

    /** Kunci baris sub kegiatan fixture pada level "Per Sub Kegiatan". */
    private string $kunci;

    protected function setUp(): void
    {
        parent::setUp();
        $this->penyusun = $this->userUnit('penyusun-spd', $this->unitB);
        $this->kunci = 's'.$this->unitA.'-'.$this->sub['0001'];
    }

    /** RAK fixture: 999.000 dibagi rata 12 bulan = 83.250/bulan. */
    private function siapSpd(): void
    {
        $this->dpaAktif();
        $this->kirim('PUT', '/spd/kebijakan', $this->kebijakan('Triwulan', 'Per Sub Kegiatan'), $this->bud)->assertOk();
    }

    private function kebijakan(string $periode, string $penerbitan): array
    {
        return ['id_periode_spd' => PeriodeSpd::where('nama_periode_spd', $periode)->value('id'),
            'id_penerbitan_spd' => PenerbitanSpd::where('nama_penerbitan_spd', $penerbitan)->value('id')];
    }

    private function buatSpd(int $periode, array $ubah = []): int
    {
        return $this->kirim('POST', '/spd', $ubah + ['id_unit' => $this->unitA, 'urutan_periode' => $periode, 'bulan_terbit' => $periode * 3 - 2], $this->penyusun)
            ->assertCreated()->json('id');
    }

    private function penomoran(): void
    {
        Penomoran::query()->create(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => 'spd', 'cakupan' => 'global', 'format_nomor' => '{URUT}/SPD/{TAHUN}',
            'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'otorisasi']);
    }

    public function test_kebijakan_periode_dan_kunci(): void
    {
        $this->kirim('PUT', '/spd/kebijakan', $this->kebijakan('Triwulan', 'Per Sub Kegiatan'), $this->penyusun)->assertForbidden();
        $this->kirim('PUT', '/spd/kebijakan', $this->kebijakan('Triwulan', 'Per Sub Kegiatan'), $this->bud)->assertOk();
        $this->halaman('/spd/kebijakan', $this->bud)->assertOk()->assertSee('Triwulan II (April – Juni)')->assertSee('id="ks_simpan"', false);

        // tanpa DPA aktif SPD tidak dapat dibuat
        $this->kirim('POST', '/spd', ['id_unit' => $this->unitA, 'urutan_periode' => 1, 'bulan_terbit' => 1], $this->penyusun)->assertUnprocessable()
            ->assertJsonPath('message', 'Belum ada jadwal DPA aktif pada TA ini. SPD dibuat dari DPA aktif (menu Penjadwalan → Jadwal).');

        $this->dpaAktif();
        $id = $this->buatSpd(1);

        // kebijakan terkunci selama ada SPD yang tidak dibatalkan
        $this->kirim('PUT', '/spd/kebijakan', $this->kebijakan('Bulan', 'Per SKPD'), $this->bud)->assertUnprocessable();
        $this->halaman('/spd/kebijakan', $this->bud)->assertSee('id="ks_terkunci"', false)->assertDontSee('id="ks_simpan"', false);
        $this->kirim('POST', "/spd/$id/aksi/batal", ['alasan' => 'Salah periode'], $this->bud)->assertOk();
        $this->kirim('PUT', '/spd/kebijakan', $this->kebijakan('Bulan', 'Per SKPD'), $this->bud)->assertOk();
        $this->halaman('/spd/kebijakan', $this->bud)->assertSee('Desember');
    }

    public function test_alur_batas_rak_dan_otorisasi(): void
    {
        $this->siapSpd();

        // header: SKPD wajib punya DPA; satu SPD aktif per SKPD-periode-jadwal
        $this->kirim('POST', '/spd', ['id_unit' => $this->unitB, 'urutan_periode' => 1, 'bulan_terbit' => 1], $this->penyusun)->assertUnprocessable()
            ->assertJsonPath('message', 'SKPD ini belum memiliki DPA belanja atau pengeluaran pembiayaan yang disahkan pada jadwal "Renja 2026".');
        $id = $this->buatSpd(1);
        $this->kirim('POST', '/spd', ['id_unit' => $this->unitA, 'urutan_periode' => 1, 'bulan_terbit' => 2], $this->penyusun)->assertUnprocessable();
        $this->assertSame([1, 3, 'triwulan'], [Spd::find($id)->periode_bulan_awal, Spd::find($id)->periode_bulan_akhir, Spd::find($id)->jenis_periode]);

        // rincian: batas TW I = RAK Jan–Mar 249.750
        $this->halaman("/spd/$id/rincian", $this->penyusun)->assertOk()->assertSee('data-kunci="'.$this->kunci.'"', false)
            ->assertSee('data-batas="249750.00"', false)->assertSee('Rincian SPD belum diisi.')->assertSee('id="spd_simpan"', false);
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => [$this->kunci => 249750.01]], $this->penyusun)->assertUnprocessable()
            ->assertJsonPath('message', '1.01.02.2.01.0001 Sub 0001: SPD kumulatif Rp 249.750,01 melebihi anggaran kas (RAK) kumulatif s.d. akhir periode Rp 249.750,00.');
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => ['s999-1' => 10]], $this->penyusun)->assertUnprocessable();
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => [$this->kunci => 249750]], $this->penyusun)->assertOk();
        $r = Spd::find($id)->rincian()->sole();
        $this->assertSame(['sub_kegiatan', $this->id, '249750.00'], [$r->level, $r->id_sub_keg_bl, $r->nilai]);

        // ajukan: penomoran wajib diatur; kembalikan wajib alasan
        $this->kirim('POST', "/spd/$id/aksi/ajukan", user: $this->pa)->assertForbidden();
        $this->kirim('POST', "/spd/$id/aksi/ajukan", user: $this->penyusun)->assertUnprocessable()
            ->assertJsonPath('message', 'Format penomoran SPD TA 2026 belum diatur. Atur di Pengaturan › Penomoran Dokumen.');
        $this->penomoran();
        $this->kirim('POST', "/spd/$id/aksi/ajukan", user: $this->penyusun)->assertOk();
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => [$this->kunci => 1]], $this->penyusun)->assertUnprocessable();
        $this->kirim('POST', "/spd/$id/aksi/kembalikan", user: $this->bud)->assertUnprocessable()->assertJsonPath('message', 'Alasan wajib diisi.');
        $this->kirim('POST', "/spd/$id/aksi/kembalikan", ['alasan' => 'Cek bulan terbit'], $this->bud)->assertOk();
        $this->kirim('POST', "/spd/$id/aksi/ajukan", user: $this->penyusun)->assertOk();
        $this->kirim('GET', '/spd/otorisasi/data?draw=1&filter[status]=diajukan', user: $this->bud)->assertOk()->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0._aksi.otorisasi', route('spd.aksi', [$id, 'otorisasi']));

        // otorisasi: pelaku harus BUD / Kuasa BUD; nomor resmi diberikan
        $this->kirim('POST', "/spd/$id/aksi/otorisasi", user: $this->bud)->assertUnprocessable()
            ->assertJsonPath('message', 'Anda belum ditetapkan sebagai BUD / Kuasa BUD aktif. Tetapkan di menu Pengaturan → Pejabat Pengelola Keuangan.');
        $this->jadikanPejabat($this->bud, 'BUD');
        $this->kirim('POST', "/spd/$id/aksi/otorisasi", user: $this->bud)->assertOk();
        $spd = Spd::find($id);
        $this->assertSame(['diotorisasi_bud', '001/SPD/2026', 1, 'Bendahara Umum Daerah'], [$spd->status, $spd->nomor_spd, $spd->nomor_urut, $spd->ttd_jabatan]);
        $this->assertSame(['ajukan', 'kembalikan', 'ajukan', 'otorisasi'], $spd->approvalLogs->pluck('langkah')->all());
        $this->kirim('POST', "/spd/$id/aksi/kunci", user: $this->bud)->assertOk();

        // TW II: batas kumulatif = RAK Jan–Jun 499.500 − akumulasi 249.750
        $id2 = $this->buatSpd(2);
        $this->halaman("/spd/$id2/rincian", $this->penyusun)->assertSee('data-akumulasi="249750.00"', false)->assertSee('data-batas="249750.00"', false);
        $this->kirim('PUT', "/spd/$id2/rincian", ['nilai' => [$this->kunci => 249751]], $this->penyusun)->assertUnprocessable();
        $this->kirim('PUT', "/spd/$id2/rincian", ['nilai' => [$this->kunci => 100000]], $this->penyusun)->assertOk();

        // batal SPD TW I: akumulasi SPD TW II turun
        $this->kirim('POST', "/spd/$id/aksi/batal", ['alasan' => 'Koreksi'], $this->bud)->assertOk();
        $this->halaman("/spd/$id2/rincian", $this->penyusun)->assertSee('data-akumulasi="0.00"', false)->assertSee('data-batas="499500.00"', false);
        $this->halaman("/spd/$id/rincian", $this->penyusun)->assertSee('001/SPD/2026')->assertSee('Koreksi')->assertDontSee('id="spd_simpan"', false);
    }

    public function test_cakupan_dan_izin(): void
    {
        $this->siapSpd();
        $id = $this->buatSpd(1);

        // PA melihat SPD SKPD-nya saja dan tidak dapat membuat SPD
        $paB = $this->userUnit('pa-kpa', $this->unitB);
        $this->kirim('GET', '/spd/data?draw=1', user: $this->pa)->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->kirim('GET', '/spd/data?draw=1', user: $paB)->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->halaman("/spd/$id/rincian", $paB)->assertNotFound();
        $this->kirim('POST', '/spd', ['id_unit' => $this->unitA, 'urutan_periode' => 2, 'bulan_terbit' => 4], $this->pa)->assertForbidden();
        $this->halaman('/spd/otorisasi', $this->penyusun)->assertForbidden();
        $this->halaman('/spd', $this->penyusun)->assertOk()->assertSee('rincian diisi per')->assertSee('Renja 2026');

        // header hanya dapat diubah saat draft; unit tidak berubah
        $this->kirim('PUT', "/spd/$id", ['id_unit' => $this->unitB, 'urutan_periode' => 2, 'bulan_terbit' => 5], $this->penyusun)->assertOk();
        $this->assertSame([$this->unitA, 2, 4, 6], [Spd::find($id)->id_unit, Spd::find($id)->urutan_periode, Spd::find($id)->periode_bulan_awal, Spd::find($id)->periode_bulan_akhir]);
        DB::table('spd')->where('id', $id)->update(['status' => 'diajukan']);
        $this->kirim('PUT', "/spd/$id", ['urutan_periode' => 3, 'bulan_terbit' => 7], $this->penyusun)->assertUnprocessable();
    }

    public function test_level_rekening_dan_skpd(): void
    {
        $this->dpaAktif();

        // per rekening, bulanan: batas Januari = 83.250
        $this->kirim('PUT', '/spd/kebijakan', $this->kebijakan('Bulan', 'Per Rekening'), $this->bud)->assertOk();
        $id = $this->buatSpd(1, ['bulan_terbit' => 1]);
        $kunci = 'r'.$this->unitA.'-'.$this->sub['0001'].'-'.$this->akun;
        $this->halaman("/spd/$id/rincian", $this->penyusun)->assertSee('data-kunci="'.$kunci.'"', false)->assertSee('data-batas="83250.00"', false)
            ->assertSee('1.01.02.2.01.0001 Sub 0001');
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => [$kunci => 83250]], $this->penyusun)->assertOk();
        $r = Spd::find($id)->rincian()->sole();
        $this->assertSame(['rekening', $this->akun, $this->id], [$r->level, $r->id_akun, $r->id_sub_keg_bl]);
        $this->kirim('POST', "/spd/$id/aksi/batal", ['alasan' => 'Ganti kebijakan'], $this->bud)->assertOk();

        // per SKPD, semester: satu baris untuk seluruh SKPD
        $this->kirim('PUT', '/spd/kebijakan', $this->kebijakan('Semester', 'Per SKPD'), $this->bud)->assertOk();
        $id = $this->buatSpd(1, ['bulan_terbit' => 1]);
        $this->halaman("/spd/$id/rincian", $this->penyusun)->assertSee('data-kunci="u"', false)->assertSee('data-batas="499500.00"', false);
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => ['u' => 499500]], $this->penyusun)->assertOk();
        $this->assertSame(['unit', null, null], [Spd::find($id)->rincian()->sole()->level, Spd::find($id)->rincian()->sole()->id_sub_keg_bl, Spd::find($id)->rincian()->sole()->id_akun]);
    }
}
