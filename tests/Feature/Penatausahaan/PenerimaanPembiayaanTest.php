<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Penatausahaan\PenerimaanPembiayaan;
use App\Models\User;
use App\Services\Penatausahaan\RealisasiPembiayaanService;
use Illuminate\Support\Facades\DB;

/** Langkah 12h2: PB01 Penerimaan Pembiayaan — Kuasa BUD catat & ajukan, BUD sahkan (= realisasi) / tolak / batal. */
class PenerimaanPembiayaanTest extends PenatausahaanTestCase
{
    private User $kuasaBud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kuasaBud = $this->userUnit('kuasa-bud', $this->unitB);
        DB::table('penomoran')->insert(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => 'penerimaan_pembiayaan', 'format_nomor' => '{URUT}/PEMB/{TAHUN}',
            'panjang_urut' => 3, 'cakupan' => 'global', 'reset_periode' => 'tahunan', 'diberikan_saat' => 'ajukan']);
    }

    private function data(int $rincian, array $ubah = []): array
    {
        return array_merge(['id_dpa_rincian' => $rincian, 'tanggal' => '2026-03-10', 'id_rkud' => $this->rkud, 'no_ref_bank' => 'NK-001', 'nilai' => 45000000,
            'uraian' => 'SiLPA TA 2025 sesuai LHP BPK', 'dasar_jenis' => 'LHP BPK', 'dasar_nomor' => '12/LHP/XIX/2026', 'dasar_tanggal' => '2026-03-01'], $ubah);
    }

    public function test_penerimaan_pembiayaan(): void
    {
        $url = '/penatausahaan/penerimaan-pembiayaan';

        // belum ada DPA aktif
        $this->kirim('POST', $url, $this->data(1), $this->kuasaBud)->assertUnprocessable()
            ->assertJsonPath('message', 'Belum ada jadwal DPA aktif pada TA ini. Penerimaan pembiayaan dicatat atas DPA pembiayaan aktif.');

        $this->dpaAktif();
        $rek = $this->dpaPembiayaan();
        $this->travelTo('2026-03-15 10:00:00');

        // halaman & menu
        $this->halaman($url, $this->kuasaBud)->assertOk()->assertSee('Penerimaan Pembiayaan')->assertSee('penerimaan_pembiayaan_info', false)
            ->assertSee('6.1.01.01.01.0001 SiLPA Tahun Sebelumnya')->assertDontSee('6.2.02.01.01.0001 Penyertaan');
        $this->halaman($url, $this->pa)->assertForbidden();

        // validasi: rekening 6.2 bukan penerimaan, dokumen dasar wajib, tanggal masa depan
        $this->kirim('POST', $url, $this->data($rek['penyertaan']), $this->kuasaBud)->assertUnprocessable()
            ->assertJsonPath('message', 'Rekening tidak termasuk penerimaan pembiayaan (6.1) DPA pembiayaan sah pada jadwal DPA aktif dalam cakupan Anda.');
        $this->kirim('POST', $url, $this->data($rek['silpa'], ['dasar_nomor' => '']), $this->kuasaBud)->assertUnprocessable()->assertJsonValidationErrors('dasar_nomor');
        $this->kirim('POST', $url, $this->data($rek['silpa'], ['tanggal' => '2026-03-20']), $this->kuasaBud)->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal penerimaan tidak boleh setelah hari ini (dana harus sudah masuk RKUD).');
        $this->kirim('POST', $url, $this->data($rek['silpa']), $this->bud)->assertForbidden();

        // simpan draft tanpa no. ref bank → ajukan ditolak
        $id = $this->kirim('POST', $url, $this->data($rek['silpa'], ['no_ref_bank' => null]), $this->kuasaBud)->assertCreated()->json('id');
        $m = PenerimaanPembiayaan::find($id);
        $this->assertSame([$this->unitB, 'draft'], [$m->id_unit, $m->status]);
        $this->kirim('POST', "$url/$id/aksi/ajukan", user: $this->kuasaBud)->assertUnprocessable()
            ->assertJsonPath('message', 'Penerimaan pembiayaan belum dapat diajukan: No. referensi bank / nota kredit wajib diisi.');
        $this->kirim('PUT', "$url/$id", $this->data($rek['silpa']), $this->kuasaBud)->assertOk();

        // ajukan → nomor; BUD tolak → perbaiki → ajukan ulang → sahkan
        $this->kirim('POST', "$url/$id/aksi/sahkan", user: $this->kuasaBud)->assertUnprocessable()->assertJsonPath('message', 'Anda tidak memiliki hak untuk aksi "sahkan".');
        $this->kirim('POST', "$url/$id/aksi/ajukan", user: $this->kuasaBud)->assertOk();
        $this->assertSame(['diajukan', '001/PEMB/2026'], [$m->fresh()->status, $m->fresh()->nomor]);
        $this->kirim('PUT', "$url/$id", $this->data($rek['silpa']), $this->kuasaBud)->assertUnprocessable();
        $this->kirim('POST', "$url/$id/aksi/tolak", user: $this->bud)->assertUnprocessable()->assertJsonPath('message', 'Alasan wajib diisi.');
        $this->kirim('POST', "$url/$id/aksi/tolak", ['alasan' => 'Nilai beda dengan LHP'], $this->bud)->assertOk();
        $this->assertSame(['ditolak', 'Nilai beda dengan LHP'], [$m->fresh()->status, $m->fresh()->alasan]);
        $this->kirim('PUT', "$url/$id", $this->data($rek['silpa'], ['nilai' => 48500000]), $this->kuasaBud)->assertOk();
        $this->kirim('POST', "$url/$id/aksi/ajukan", user: $this->kuasaBud)->assertOk();
        $this->assertSame('001/PEMB/2026', $m->fresh()->nomor);

        $svc = app(RealisasiPembiayaanService::class);
        $kunci = $this->unitB.'-'.$m->id_akun;
        $this->assertSame(['0.00', '48500000.00'], [$svc->rekening(['tahun' => self::TAHUN])[$kunci]['realisasi'], $svc->rekening(['tahun' => self::TAHUN])[$kunci]['proses']]);
        $this->kirim('POST', "$url/$id/aksi/sahkan", user: $this->bud)->assertOk()->assertJsonPath('message', 'Penerimaan pembiayaan "001/PEMB/2026 – 6.1.01.01.01.0001 SiLPA Tahun Sebelumnya" disahkan.');
        $r = $svc->rekening(['tahun' => self::TAHUN])[$kunci];
        $this->assertSame(['50000000.00', '48500000.00', '1500000.00'], [$r['anggaran'], $r['realisasi'], $r['sisa']]);
        $this->assertSame('0.00', $svc->rekening(['tahun' => self::TAHUN, 'per' => '2026-03-09'])[$kunci]['realisasi']);
        $this->assertSame(['ajukan', 'tolak', 'ajukan', 'sahkan'], DB::table('approval_log')->where('dokumen_type', 'penerimaan_pembiayaan')->orderBy('id')->pluck('langkah')->all());

        // daftar: baris & aksi tersedia untuk BUD
        $baris = $this->kirim('GET', "$url/data?draw=1", user: $this->bud)->assertOk()->json('data.0');
        $this->assertSame(['001/PEMB/2026', '6.1.01.01.01.0001 SiLPA Tahun Sebelumnya', 'LHP BPK 12/LHP/XIX/2026 tgl 01-03-2026', 'Disahkan'],
            [$baris['nomor_teks'], $baris['rekening_teks'], $baris['dasar_teks'], $baris['status_teks']]);
        $this->assertSame(['batal'], array_keys($baris['_aksi']));

        // batal dari disahkan (beralasan) → realisasi hilang; hapus hanya draft tanpa nomor
        $this->kirim('DELETE', "$url/$id", user: $this->kuasaBud)->assertUnprocessable();
        $this->kirim('POST', "$url/$id/aksi/batal", ['alasan' => 'Salah catat'], $this->bud)->assertOk();
        $this->assertSame('0.00', $svc->rekening(['tahun' => self::TAHUN])[$kunci]['realisasi']);
        $draft = $this->kirim('POST', $url, $this->data($rek['silpa']), $this->kuasaBud)->assertCreated()->json('id');
        $this->kirim('DELETE', "$url/$draft", user: $this->kuasaBud)->assertOk();
    }
}
