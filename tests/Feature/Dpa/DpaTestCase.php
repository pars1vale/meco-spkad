<?php

namespace Tests\Feature\Dpa;

use App\Models\Penjadwalan\Tahap;
use App\Models\Referensi\Jabatan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Penganggaran\PenganggaranTestCase;

/** Fixture bersama langkah 9–10: sub kegiatan berincian + RAK bagi rata, RKA pendapatan, user TAPD/admin/BUD unit B. */
abstract class DpaTestCase extends PenganggaranTestCase
{
    protected User $verifikator;

    protected User $admin;

    protected User $bud;

    protected int $id;

    protected int $pendapatan;

    protected int $rincian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRka();
        DB::table('jadwal')->where('id', $this->jadwal)->update(['id_tahap' => Tahap::where('kode', 'MURNI')->value('id'), 'allow_rak' => true]);
        $this->verifikator = $this->userUnit('tapd', $this->unitB);
        $this->admin = $this->userUnit('admin-anggaran', $this->unitB);
        $this->bud = $this->userUnit('bud', $this->unitB);

        $this->id = $this->dokumen('1000000', ['DAU' => '999000']);
        $kel = $this->kelompok($this->id, 'subtitle', 'Rapat');
        $this->rincian = $this->kirim('POST', "/penganggaran/rka-belanja/{$this->id}/rincian", $this->dataRincian($this->id, $kel))->assertCreated()->json('id');
        $this->kirim('POST', "/penganggaran/rak/{$this->id}/bagi-rata")->assertOk();

        $akun = DB::table('akun')->insertGetId(['tahun_anggaran' => self::TAHUN, 'kode_akun' => '4.1.01.01.01.0001', 'nama_akun' => 'Pajak', 'level' => 6, 'jenis_akun' => 'pendapatan']);
        $this->pendapatan = $this->kirim('POST', '/penganggaran/rka-pendapatan', ['id_unit' => $this->unitA, 'id_akun' => $akun, 'uraian' => 'Pajak hotel', 'nilai' => 1500000])->assertCreated()->json('id');
    }

    /** Ajukan, validasi, tetapkan & kunci anggaran jadwal fixture. */
    protected function kunciAnggaran(): void
    {
        $this->kirim('POST', "/penganggaran/renja/{$this->id}/ajukan", user: $this->pa)->assertOk();
        $this->kirim('POST', "/penganggaran/rka-pendapatan/{$this->pendapatan}/ajukan", user: $this->pa)->assertOk();
        foreach (['sub_keg_bl' => $this->id, 'rka_pendapatan' => $this->pendapatan] as $jenis => $id) {
            foreach (['verifikasi', 'validasi'] as $aksi) {
                $this->kirim('POST', "/penganggaran/verifikasi/$jenis/$id/$aksi", user: $this->verifikator)->assertOk();
            }
        }
        DB::table('jadwal')->where('id', $this->jadwal)->update(['status' => 'ditutup']);
        $this->kirim('POST', "/penganggaran/penetapan/{$this->jadwal}/tetapkan", user: $this->verifikator)->assertOk();
        DB::table('dokumen_penetapan')->insert(['id_jadwal' => $this->jadwal, 'jenis' => 'perda_apbd', 'nomor' => '1 Tahun 2026', 'tanggal' => '2026-12-20']);
        $this->kirim('POST', "/penganggaran/penetapan/{$this->jadwal}/kunci", user: $this->verifikator)->assertOk();
    }

    protected function halaman(string $uri, User $user)
    {
        return $this->actingAs($user)->withSession(['tahun_anggaran' => self::TAHUN])->get($uri);
    }

    protected function tetapkanPpkd(): void
    {
        $profil = DB::table('pegawai_profil')->insertGetId(['nama' => 'Kepala BKAD', 'nip' => '197001012000011001']);
        $pegawai = DB::table('pegawai')->insertGetId(['id_pegawai_profil' => $profil, 'id_unit' => $this->unitB, 'tahun_anggaran' => self::TAHUN, 'status' => 'aktif']);
        DB::table('unit_pejabat')->insert(['id_unit' => $this->unitB, 'id_pegawai' => $pegawai, 'id_jabatan' => Jabatan::where('kode', 'PPKD')->value('id'),
            'tahun_anggaran' => self::TAHUN, 'berlaku_mulai' => '2026-01-01', 'status' => 'aktif']);
    }

    /** Anggaran dikunci → DPA dibentuk & dikunci → jadwal dijadikan DPA aktif (jalan pintas lewat DB untuk status DPA). */
    protected function dpaAktif(): void
    {
        $this->kunciAnggaran();
        $this->kirim('POST', "/dpa/bentuk/{$this->jadwal}", user: $this->admin)->assertOk();
        DB::table('dpa')->update(['status' => 'dikunci']);
        DB::table('jadwal')->where('id', $this->jadwal)->update(['is_dpa_aktif' => true]);
    }

    /** Tetapkan pegawai user sebagai pejabat (mis. BUD) unit B. */
    protected function jadikanPejabat(User $user, string $kode): void
    {
        DB::table('unit_pejabat')->insert(['id_unit' => $this->unitB, 'id_pegawai' => $user->pegawaiAktif(self::TAHUN)->id,
            'id_jabatan' => Jabatan::where('kode', $kode)->value('id'), 'tahun_anggaran' => self::TAHUN, 'berlaku_mulai' => '2026-01-01', 'status' => 'aktif']);
    }
}
