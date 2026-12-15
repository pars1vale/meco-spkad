<?php

namespace Tests\Feature\Penganggaran;

use App\Models\Penganggaran\RkaPembiayaan;
use App\Models\Penganggaran\RkaPendapatan;
use Illuminate\Support\Facades\DB;

/** Langkah 8d: RKA pendapatan & pembiayaan. */
class RkaNonBelanjaTest extends PenganggaranTestCase
{
    private array $akunKode = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('jadwal')->where('id', $this->jadwal)->update(['allow_rincian_belanja' => true]);

        foreach ([
            ['4.1.01.01.01.0001', 6, 'pendapatan'], ['4.1.01.01.01', 5, 'pendapatan'],
            ['6.1.01.01.01.0001', 6, 'pembiayaan'], ['6.2.02.01.01.0001', 6, 'pembiayaan'], ['6.3.01.01.01.0001', 6, 'pembiayaan'],
            ['5.1.02.01.01.0001', 6, 'belanja'],
        ] as [$kode, $level, $jenis]) {
            $this->akunKode[$kode] = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => $kode, 'nama_akun' => "Akun $kode", 'level' => $level, 'jenis_akun' => $jenis]);
        }
    }

    private function data(string $akun, array $ubah = []): array
    {
        return $ubah + ['id_unit' => $this->unitA, 'id_akun' => $this->akunKode[$akun], 'uraian' => 'Retribusi pelayanan', 'nilai' => 25000000, 'id_sumber_dana' => $this->dana['DAU']];
    }

    public function test_pendapatan_crud_dan_aturan(): void
    {
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/penganggaran/rka-pendapatan')->assertOk()->assertSee('RKA Pendapatan');
        $this->kirim('GET', '/penganggaran/rka-pendapatan/opsi-akun')->assertOk()->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $this->akunKode['4.1.01.01.01.0001']);

        $id = $this->kirim('POST', '/penganggaran/rka-pendapatan', $this->data('4.1.01.01.01.0001'))->assertCreated()->json('id');
        $m = RkaPendapatan::find($id);
        $this->assertSame([$this->jadwal, 'draft', '25000000.00'], [$m->id_jadwal, $m->status, $m->nilai]);

        foreach (['4.1.01.01.01', '5.1.02.01.01.0001', '6.1.01.01.01.0001'] as $salah) {
            $this->kirim('POST', '/penganggaran/rka-pendapatan', $this->data($salah))
                ->assertUnprocessable()->assertJsonPath('message', 'Akun harus akun pendapatan level 6 yang aktif pada TA jadwal.');
        }
        $this->kirim('POST', '/penganggaran/rka-pendapatan', $this->data('4.1.01.01.01.0001', ['id_unit' => $this->unitB]))
            ->assertUnprocessable()->assertJsonPath('message', 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        $this->kirim('POST', '/penganggaran/rka-pendapatan', $this->data('4.1.01.01.01.0001', ['nilai' => 0]))->assertUnprocessable()->assertJsonValidationErrors('nilai');

        // ubah: unit terkunci, sumber dana opsional
        $this->kirim('PUT', "/penganggaran/rka-pendapatan/$id", $this->data('4.1.01.01.01.0001', ['id_unit' => $this->unitB, 'id_sumber_dana' => null, 'nilai' => 30000000]))->assertOk();
        $this->assertSame([$this->unitA, null, '30000000.00'], [$m->fresh()->id_unit, $m->fresh()->id_sumber_dana, $m->fresh()->nilai]);

        $this->kirim('GET', '/penganggaran/rka-pendapatan/data?draw=1')->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.akun_teks', '4.1.01.01.01.0001 Akun 4.1.01.01.01.0001')->assertJsonPath('data.0._aksi.ajukan', null);

        // gerbang tertutup
        DB::table('jadwal')->where('id', $this->jadwal)->update(['allow_rincian_belanja' => false]);
        $this->kirim('DELETE', "/penganggaran/rka-pendapatan/$id")->assertUnprocessable();
        $this->kirim('GET', '/penganggaran/rka-pendapatan/data?draw=1')->assertJsonPath('data.0._boleh.edit', false);
        DB::table('jadwal')->where('id', $this->jadwal)->update(['allow_rincian_belanja' => true]);
        $this->kirim('DELETE', "/penganggaran/rka-pendapatan/$id")->assertOk();
        $this->assertSoftDeleted('rka_pendapatan', ['id' => $id]);
    }

    public function test_pembiayaan_arah_dan_ajukan(): void
    {
        $this->actingAs($this->operator)->withSession(['tahun_anggaran' => self::TAHUN])->get('/penganggaran/rka-pembiayaan')->assertOk()->assertSee('RKA Pembiayaan');
        $this->kirim('GET', '/penganggaran/rka-pembiayaan/opsi-akun')->assertJsonCount(2, 'results');

        $terima = $this->kirim('POST', '/penganggaran/rka-pembiayaan', $this->data('6.1.01.01.01.0001', ['uraian' => 'SiLPA']))->assertCreated()->json('id');
        $keluar = $this->kirim('POST', '/penganggaran/rka-pembiayaan', $this->data('6.2.02.01.01.0001', ['uraian' => 'Penyertaan modal']))->assertCreated()->json('id');
        $this->kirim('POST', '/penganggaran/rka-pembiayaan', $this->data('6.3.01.01.01.0001'))
            ->assertUnprocessable()->assertJsonPath('message', 'Akun harus akun pembiayaan level 6 (penerimaan 6.1 atau pengeluaran 6.2) yang aktif pada TA jadwal.');

        $this->kirim('GET', '/penganggaran/rka-pembiayaan/data?draw=1&filter[arah]=pengeluaran')
            ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.arah', 'Pengeluaran')->assertJsonPath('data.0.id', $keluar);

        // ajukan: hanya PA/KPA
        $this->kirim('POST', "/penganggaran/rka-pembiayaan/$terima/ajukan")->assertForbidden();
        $this->kirim('GET', '/penganggaran/rka-pembiayaan/data?draw=1', user: $this->pa)->assertJsonPath('data.0._aksi.ajukan', route('penganggaran.rka-pembiayaan.ajukan', $terima));
        $this->kirim('POST', "/penganggaran/rka-pembiayaan/$terima/ajukan", user: $this->pa)->assertOk();
        $this->assertSame('diajukan', RkaPembiayaan::find($terima)->status);
        $this->assertSame(1, RkaPembiayaan::find($terima)->approvalLogs()->count());
        $this->kirim('PUT', "/penganggaran/rka-pembiayaan/$terima", $this->data('6.1.01.01.01.0001'))
            ->assertUnprocessable()->assertJsonPath('message', 'Dokumen berstatus "diajukan" tidak dapat diubah.');

        // ajukan semua: sisa satu baris draft
        $this->actingAs($this->pa)->withSession(['tahun_anggaran' => self::TAHUN])->get('/penganggaran/rka-pembiayaan')->assertSee('Ajukan semua draft');
        $this->kirim('POST', '/penganggaran/rka-pembiayaan/ajukan-semua', user: $this->pa)->assertOk()->assertJsonPath('message', '1 baris diajukan, 0 dilewati.');
        $this->assertSame('diajukan', RkaPembiayaan::find($keluar)->status);
        $this->kirim('POST', '/penganggaran/rka-pembiayaan/ajukan-semua', user: $this->pa)->assertOk()->assertJsonPath('message', '0 baris diajukan, 0 dilewati.');
    }

    public function test_cakupan_unit(): void
    {
        $id = $this->kirim('POST', '/penganggaran/rka-pendapatan', $this->data('4.1.01.01.01.0001'))->assertCreated()->json('id');
        $lain = $this->userUnit('operator-skpd', $this->unitB);

        $this->kirim('GET', '/penganggaran/rka-pendapatan/data?draw=1', user: $lain)->assertJsonPath('recordsTotal', 0);
        $this->kirim('PUT', "/penganggaran/rka-pendapatan/$id", $this->data('4.1.01.01.01.0001'), $lain)->assertNotFound();
        $this->kirim('POST', '/penganggaran/rka-pendapatan/hapus-banyak', ['ids' => [$id]], $lain)->assertOk();
        $this->assertNotSoftDeleted('rka_pendapatan', ['id' => $id]);
        $this->kirim('GET', '/penganggaran/rka-pendapatan/data?draw=1', user: $this->tapd)->assertJsonPath('recordsTotal', 1);
    }
}
