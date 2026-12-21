<?php

namespace Tests\Feature\Sistem;

use App\Models\Penatausahaan\PenerimaanPembiayaan;
use App\Models\Sistem\ApprovalLog;
use App\Models\Sistem\Penomoran;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Penatausahaan\PenatausahaanTestCase;

/**
 * Bypass kontrol intern super-admin (config spkad.admin_bypass_kontrol / ADMIN_BYPASS_KONTROL): tanpa pegawai aktif,
 * tanpa pemisahan tugas, penandatangan SPD/SP2D dari pejabat tercatat; ditandai di approval_log; mati di production.
 */
class BypassKontrolAdminTest extends PenatausahaanTestCase
{
    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superAdmin = User::factory()->create(['username' => 'admin-uji']);
        $this->superAdmin->assignRole('super-admin');
        foreach (['penerimaan_pembiayaan' => '{URUT}/PEMB/{TAHUN}', 'spd' => '{URUT}/SPD/{TAHUN}'] as $jenis => $format) {
            Penomoran::query()->create(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => $jenis, 'cakupan' => 'global', 'format_nomor' => $format,
                'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'ajukan']);
        }
    }

    private function dataPenerimaan(int $rincian, User $user, string $ref = 'NK-1'): int
    {
        return $this->kirim('POST', '/penatausahaan/penerimaan-pembiayaan', ['id_dpa_rincian' => $rincian, 'tanggal' => self::TAHUN.'-03-10',
            'id_rkud' => $this->rkud, 'no_ref_bank' => $ref, 'nilai' => 1000000, 'uraian' => 'SiLPA', 'dasar_jenis' => 'LHP BPK',
            'dasar_nomor' => '1/LHP', 'dasar_tanggal' => self::TAHUN.'-03-01'], $user)->assertCreated()->json('id');
    }

    public function test_bawaan_mati_kontrol_tetap_berlaku(): void
    {
        $this->dpaAktif();
        $id = $this->dataPenerimaan($this->dpaPembiayaan()['silpa'], $this->superAdmin);
        $this->assertFalse($this->superAdmin->bypassKontrol());
        $this->kirim('POST', "/penatausahaan/penerimaan-pembiayaan/$id/aksi/ajukan", user: $this->superAdmin)->assertUnprocessable()
            ->assertJsonPath('message', 'Akun Anda belum tertaut ke data pegawai aktif TA 2026. Hubungi admin untuk menautkannya di Manajemen User.');
    }

    public function test_bypass_pegawai_dan_pisah_tugas_ditandai(): void
    {
        config(['spkad.admin_bypass_kontrol' => true]);
        $this->dpaAktif();
        $silpa = $this->dpaPembiayaan()['silpa'];
        $id = $this->dataPenerimaan($silpa, $this->superAdmin);

        // super-admin tanpa pegawai: ajukan lalu sahkan sendiri
        $this->kirim('POST', "/penatausahaan/penerimaan-pembiayaan/$id/aksi/ajukan", user: $this->superAdmin)->assertOk();
        $this->kirim('POST', "/penatausahaan/penerimaan-pembiayaan/$id/aksi/sahkan", user: $this->superAdmin)->assertOk();
        $this->assertSame('disahkan', PenerimaanPembiayaan::find($id)->status);
        $log = ApprovalLog::query()->where('dokumen_type', 'penerimaan_pembiayaan')->where('dokumen_id', $id)->orderBy('id')->get();
        $this->assertSame([['ajukan', null, $this->superAdmin->id, 'pegawai'], ['sahkan', null, $this->superAdmin->id, 'pegawai,pisah_tugas']],
            $log->map(fn ($l) => [$l->langkah, $l->id_pegawai, $l->id_user, $l->kontrol_dilewati])->all());
        $this->assertSame(['pegawai aktif', 'pemisahan tugas'], $log[1]->daftarDilewati());

        // role lain tidak ikut: Kuasa BUD yang membuat tidak boleh mengesahkan sendiri walau diberi hak sahkan
        $kuasaBud = $this->userUnit('kuasa-bud', $this->unitB);
        $this->assertFalse($kuasaBud->bypassKontrol());
        $id2 = $this->dataPenerimaan($silpa, $kuasaBud, 'NK-2');
        $kuasaBud->givePermissionTo('penerimaan-pembiayaan.sahkan');
        $this->kirim('POST', "/penatausahaan/penerimaan-pembiayaan/$id2/aksi/ajukan", user: $kuasaBud)->assertOk();
        $this->kirim('POST', "/penatausahaan/penerimaan-pembiayaan/$id2/aksi/sahkan", user: $kuasaBud)->assertUnprocessable()
            ->assertJsonPath('message', 'Pemisahan tugas: Anda tidak dapat memproses dokumen yang Anda buat sendiri.');
        $this->assertNull(ApprovalLog::query()->where('dokumen_id', $id2)->where('dokumen_type', 'penerimaan_pembiayaan')->value('kontrol_dilewati'));

        // production: bypass tidak pernah aktif
        $this->app['env'] = 'production';
        $this->assertFalse($this->superAdmin->fresh()->bypassKontrol());
        $this->app['env'] = 'testing';
    }

    public function test_otorisasi_spd_memakai_pejabat_tercatat(): void
    {
        config(['spkad.admin_bypass_kontrol' => true]);
        $this->siapSpd();
        $this->dpaPembiayaan();
        $this->jadikanPejabat($this->bud, 'BUD');
        DB::table('spd')->whereNotNull('nomor_urut')->update(['nomor_urut' => DB::raw('nomor_urut + 900')]); // fixture DB tidak lewat counter

        $kunci = 'b'.DB::table('akun')->where('kode_akun', '6.2.02.01.01.0001')->value('id');
        $id = $this->kirim('POST', '/spd', ['id_unit' => $this->unitB, 'urutan_periode' => 2, 'bulan_terbit' => 4], $this->superAdmin)->assertCreated()->json('id');
        $this->kirim('PUT', "/spd/$id/rincian", ['nilai' => [$kunci => 1000000]], $this->superAdmin)->assertOk();
        $this->kirim('POST', "/spd/$id/aksi/ajukan", user: $this->superAdmin)->assertOk();
        $this->kirim('POST', "/spd/$id/aksi/otorisasi", user: $this->superAdmin)->assertOk();

        $spd = DB::table('spd')->find($id);
        $this->assertSame([$this->bud->pegawaiProfil->nama, 'diotorisasi_bud'], [$spd->ttd_nama, $spd->status]);
        $this->assertSame('pegawai,pisah_tugas,pejabat', ApprovalLog::query()->where('dokumen_type', 'spd')->where('dokumen_id', $id)
            ->where('langkah', 'otorisasi')->value('kontrol_dilewati'));
        $this->halaman("/spd/$id/rincian", $this->superAdmin)->assertOk()->assertSee('Kontrol dilewati admin: pegawai aktif, pemisahan tugas, pejabat BUD / Kuasa BUD')
            ->assertSee('Akun admin-uji');

        // tanpa pejabat tercatat sama sekali tetap ditolak
        DB::table('unit_pejabat')->delete();
        $lain = $this->kirim('POST', '/spd', ['id_unit' => $this->unitB, 'urutan_periode' => 3, 'bulan_terbit' => 7], $this->superAdmin)->assertCreated()->json('id');
        $this->kirim('PUT', "/spd/$lain/rincian", ['nilai' => [$kunci => 1000]], $this->superAdmin)->assertOk();
        $this->kirim('POST', "/spd/$lain/aksi/ajukan", user: $this->superAdmin)->assertOk();
        $this->kirim('POST', "/spd/$lain/aksi/otorisasi", user: $this->superAdmin)->assertUnprocessable()
            ->assertJsonPath('message', 'Belum ada pejabat BUD / KUASA BUD aktif pada TA 2026 sebagai penandatangan. Tetapkan di menu Pengaturan → Pejabat Pengelola Keuangan.');
    }
}
