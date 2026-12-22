<?php

namespace Tests\Feature\Fondasi;

use App\Exceptions\AturanBisnisException;
use App\Models\Penatausahaan\Spj;
use App\Models\Penganggaran\RkaPendapatan;
use App\Models\Sistem\ApprovalLog;
use App\Models\Sistem\Penomoran;
use App\Models\User;
use App\Services\Sistem\DokumenWorkflowService;
use App\Services\Sistem\PenomoranService;
use App\Support\MenuSidebar;
use Database\Seeders\ReferensiSistemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Langkah 6: DokumenWorkflowService, PenomoranService, cakupan unit, sidebar berbasis permission.
 */
class FondasiTest extends TestCase
{
    use RefreshDatabase;

    private const TAHUN = 2026;

    private DokumenWorkflowService $workflow;

    private int $unitA;

    private int $unitB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolePermissionSeeder::class, ReferensiSistemSeeder::class]);
        session(['tahun_anggaran' => self::TAHUN]); // seperti setelah pilih tahun anggaran
        $this->workflow = app(DokumenWorkflowService::class);

        $this->unitA = $this->buatUnit('1.01.0.00.0.00.01.0000', 'Dinas A');
        $this->unitB = $this->buatUnit('1.02.0.00.0.00.01.0000', 'Dinas B');
    }

    // ---------------------------------------------------------------- workflow

    public function test_alur_spj_lengkap_dengan_nomor_dan_log(): void
    {
        $this->aturPenomoran('spj', '{URUT}/SPJ/{KODE_UNIT}/{BULAN_ROMAWI}/{TAHUN}', cakupan: 'unit', diberikanSaat: 'ajukan');
        $bendahara = $this->buatUser('bendahara-pengeluaran', $this->unitA);
        $ppk = $this->buatUser('ppk-skpd', $this->unitA);

        $spj = $this->buatSpj($bendahara);
        $this->assertNull($spj->nomor_spj);

        $this->actingAs($bendahara);
        $spj = $this->workflow->jalankan($spj, 'ajukan');
        $this->assertSame('diajukan', $spj->status);
        $this->assertSame(1, $spj->nomor_urut);
        $this->assertSame('0001/SPJ/1.01.0.00.0.00.01.0000/'.$this->romawiBulanIni().'/2026', $spj->nomor_spj);

        $this->actingAs($ppk);
        $spj = $this->workflow->jalankan($spj, 'sahkan');
        $this->assertSame('disahkan_ppk', $spj->fresh()->status);
        $this->assertSame(1, $spj->fresh()->nomor_urut, 'nomor tidak berubah setelah sudah diberikan');

        $log = ApprovalLog::query()->where('dokumen_type', 'spj')->where('dokumen_id', $spj->id)->orderBy('id')->get();
        $this->assertSame(['ajukan', 'sahkan'], $log->pluck('langkah')->all());
        $this->assertSame(['draft', 'diajukan'], $log->pluck('status_dari')->all());
        $this->assertSame($ppk->pegawaiAktif(self::TAHUN)->id, $log[1]->id_pegawai);
        $this->assertCount(2, $spj->approvalLogs);
    }

    public function test_tanpa_permission_ditolak(): void
    {
        $this->aturPenomoran('spj');
        $bendahara = $this->buatUser('bendahara-pengeluaran', $this->unitA);
        $spj = $this->ajukanSpj($bendahara);

        $this->actingAs($bendahara);
        $this->assertGagal('tidak memiliki hak', fn () => $this->workflow->jalankan($spj, 'sahkan'));
        $this->assertSame('diajukan', $spj->fresh()->status);
    }

    public function test_status_asal_salah_ditolak(): void
    {
        $ppk = $this->buatUser('ppk-skpd', $this->unitA);
        $spj = $this->buatSpj($this->buatUser('bendahara-pengeluaran', $this->unitA));

        $this->actingAs($ppk);
        $this->assertGagal('status dokumen saat ini "draft"', fn () => $this->workflow->jalankan($spj, 'sahkan'));
    }

    public function test_tolak_wajib_alasan_dan_alasan_tercatat(): void
    {
        $this->aturPenomoran('spj');
        $spj = $this->ajukanSpj($this->buatUser('bendahara-pengeluaran', $this->unitA));
        $this->actingAs($this->buatUser('ppk-skpd', $this->unitA));

        $this->assertGagal('Alasan wajib diisi', fn () => $this->workflow->jalankan($spj, 'tolak', '   '));

        $this->workflow->jalankan($spj, 'tolak', 'Bukti belanja kurang');
        $this->assertSame('ditolak', $spj->fresh()->status);
        $this->assertSame('Bukti belanja kurang', ApprovalLog::query()->latest('id')->value('catatan'));
    }

    public function test_pemisahan_tugas(): void
    {
        $this->aturPenomoran('spj');
        $rangkap = $this->buatUser(['bendahara-pengeluaran', 'ppk-skpd'], $this->unitA);
        $spj = $this->ajukanSpj($rangkap);

        $this->actingAs($rangkap);
        $this->assertGagal('Pemisahan tugas', fn () => $this->workflow->jalankan($spj, 'sahkan'));
    }

    public function test_unit_lain_ditolak_dan_semua_unit_boleh(): void
    {
        $this->aturPenomoran('spj');
        $spj = $this->ajukanSpj($this->buatUser('bendahara-pengeluaran', $this->unitA));

        $ppkUnitB = $this->buatUser('ppk-skpd', $this->unitB);
        $this->actingAs($ppkUnitB);
        $this->assertGagal('di luar cakupan akses', fn () => $this->workflow->jalankan($spj, 'sahkan'));

        $this->assertFalse($ppkUnitB->can('akses-unit', $this->unitA));
        $this->assertTrue($ppkUnitB->can('akses-unit', $this->unitB));
        $this->assertTrue($this->buatUser('bud', $this->unitB)->can('akses-unit', $this->unitA), 'bud punya data.semua-unit');
        $this->assertSame([$spj->id], Spj::query()->aksesUnit($this->buatUser('ppk-skpd', $this->unitA))->pluck('id')->all());
        $this->assertSame([], Spj::query()->aksesUnit($ppkUnitB)->pluck('id')->all());
    }

    public function test_sub_unit_ikut_terakses_oleh_skpd_induk(): void
    {
        $subUnit = $this->buatUnit('1.01.0.00.0.00.01.0001', 'UPTD A', induk: $this->unitA);
        $user = $this->buatUser('ppk-skpd', $this->unitA);

        $this->assertEqualsCanonicalizing([$this->unitA, $subUnit], $user->unitIdsAkses(self::TAHUN));
    }

    public function test_akun_tanpa_pegawai_ditolak(): void
    {
        $this->aturPenomoran('spj');
        $spj = $this->buatSpj($this->buatUser('bendahara-pengeluaran', $this->unitA));
        $tanpaPegawai = User::factory()->create();
        $tanpaPegawai->assignRole(['bendahara-pengeluaran', 'admin-anggaran']); // admin-anggaran: data.semua-unit

        $this->actingAs($tanpaPegawai);
        $this->assertGagal('belum tertaut ke data pegawai', fn () => $this->workflow->jalankan($spj, 'ajukan'));
        $this->assertSame('draft', $spj->fresh()->status);
    }

    public function test_aksi_tersedia_dan_boleh_diubah(): void
    {
        $this->aturPenomoran('spj');
        $bendahara = $this->buatUser('bendahara-pengeluaran', $this->unitA);
        $ppk = $this->buatUser('ppk-skpd', $this->unitA);
        $spj = $this->buatSpj($bendahara);

        $this->assertSame(['ajukan'], $this->workflow->aksiTersedia($spj, $bendahara));
        $this->assertSame([], $this->workflow->aksiTersedia($spj, $ppk));
        $this->assertTrue($this->workflow->bolehDiubah($spj));

        $this->actingAs($bendahara);
        $spj = $this->workflow->jalankan($spj, 'ajukan');
        $this->assertSame(['sahkan', 'tolak'], $this->workflow->aksiTersedia($spj, $ppk));
        $this->assertFalse($this->workflow->bolehDiubah($spj));
        $this->assertGagal('tidak dapat diubah', fn () => $this->workflow->pastikanBolehDiubah($spj));
    }

    public function test_alur_rka_pendapatan_tahun_dari_jadwal(): void
    {
        $pa = $this->buatUser('pa-kpa', $this->unitA);
        $tapd = $this->buatUser('tapd', $this->unitB);
        $tapd2 = $this->buatUser('tapd', $this->unitB);

        $this->actingAs($pa);
        $rka = RkaPendapatan::query()->create([
            'id_jadwal' => $this->buatJadwal(),
            'id_unit' => $this->unitA,
            'id_akun' => $this->buatAkun(),
            'uraian' => 'Retribusi pasar',
            'nilai' => 1_000_000,
        ]);

        $rka = $this->workflow->jalankan($rka, 'ajukan');
        $this->actingAs($tapd);
        $rka = $this->workflow->jalankan($rka, 'verifikasi');
        $rka = $this->workflow->jalankan($rka, 'validasi');
        $this->actingAs($tapd2);
        $rka = $this->workflow->jalankan($rka, 'tetapkan');
        $rka = $this->workflow->jalankan($rka, 'kunci');

        $this->assertSame('dikunci', $rka->fresh()->status);
        $this->assertSame(5, $rka->approvalLogs()->count());
    }

    public function test_cek_tambahan_menggagalkan_seluruh_transaksi_termasuk_nomor(): void
    {
        $this->aturPenomoran('spj', diberikanSaat: 'ajukan');
        $bendahara = $this->buatUser('bendahara-pengeluaran', $this->unitA);
        $spj = $this->buatSpj($bendahara);

        $this->actingAs($bendahara);
        $this->assertGagal('ditolak cek modul', fn () => $this->workflow->jalankan($spj, 'ajukan', cek: function () {
            throw new AturanBisnisException('ditolak cek modul');
        }));

        $this->assertSame('draft', $spj->fresh()->status);
        $this->assertNull($spj->fresh()->nomor_spj);
        $this->assertSame(0, Penomoran::query()->sum('nomor_terakhir'), 'counter ikut rollback: tidak ada nomor terbuang');
        $this->assertSame(0, ApprovalLog::query()->count());
    }

    // ---------------------------------------------------------------- penomoran

    public function test_penomoran_belum_diatur_menggagalkan_transisi(): void
    {
        $bendahara = $this->buatUser('bendahara-pengeluaran', $this->unitA);
        $spj = $this->buatSpj($bendahara);

        $this->actingAs($bendahara);
        $this->assertGagal('Format penomoran SPJ TA 2026 belum diatur', fn () => $this->workflow->jalankan($spj, 'ajukan'));
        $this->assertSame('draft', $spj->fresh()->status);
    }

    public function test_penomoran_diberikan_saat_otorisasi_bukan_saat_ajukan(): void
    {
        $this->aturPenomoran('spj', diberikanSaat: 'otorisasi');
        $spj = $this->ajukanSpj($this->buatUser('bendahara-pengeluaran', $this->unitA));
        $this->assertNull($spj->fresh()->nomor_spj);

        $this->actingAs($this->buatUser('ppk-skpd', $this->unitA));
        $this->workflow->jalankan($spj, 'sahkan');
        $this->assertSame('0001/SPJ/2026', $spj->fresh()->nomor_spj);
    }

    public function test_penomoran_urut_per_unit_dan_global(): void
    {
        $service = app(PenomoranService::class);
        $this->aturPenomoran('spj', '{URUT}-{KODE_UNIT}', cakupan: 'unit', panjang: 3);
        $this->aturPenomoran('spp', 'SPP-{JENIS}-{URUT}', panjang: 2);

        $bendaharaA = $this->buatUser('bendahara-pengeluaran', $this->unitA);
        $bendaharaB = $this->buatUser('bendahara-pengeluaran', $this->unitB);

        $nomor = DB::transaction(fn () => [
            $service->berikan($this->buatSpj($bendaharaA), ['ajukan']),
            $service->berikan($this->buatSpj($bendaharaA), ['ajukan']),
            $service->berikan($this->buatSpj($bendaharaB), ['ajukan']),
        ]);

        $this->assertSame(['001-1.01.0.00.0.00.01.0000', '002-1.01.0.00.0.00.01.0000', '001-1.02.0.00.0.00.01.0000'], $nomor);

        // template + 2 counter unit; template global spp belum tersentuh
        $this->assertSame(3, Penomoran::query()->where('jenis_dokumen', 'spj')->count());
        $template = $service->template(self::TAHUN, 'spp');
        $this->assertSame('SPP-LS-01', $service->pratinjau($template));

        $this->assertNull(DB::transaction(fn () => $service->berikan($this->buatSpj($bendaharaA), ['otorisasi'])), 'bukan momennya');
    }

    public function test_penomoran_reset_bulanan(): void
    {
        $service = app(PenomoranService::class);
        $this->aturPenomoran('spj', '{URUT}/{BULAN}', reset: 'bulanan');
        $bendahara = $this->buatUser('bendahara-pengeluaran', $this->unitA);

        $this->travelTo('2026-03-10');
        $maret = DB::transaction(fn () => [$service->berikan($this->buatSpj($bendahara), ['ajukan']), $service->berikan($this->buatSpj($bendahara), ['ajukan'])]);
        $this->travelTo('2026-04-01');
        $april = DB::transaction(fn () => $service->berikan($this->buatSpj($bendahara), ['ajukan']));

        $this->assertSame(['0001/03', '0002/03'], $maret);
        $this->assertSame('0001/04', $april);
    }

    public function test_validasi_format_nomor(): void
    {
        $this->assertNull(PenomoranService::validasiFormat('{URUT}/SPJ/{KODE_UNIT}/{BULAN_ROMAWI}/{TAHUN}'));
        $this->assertStringContainsString('wajib memuat {URUT}', PenomoranService::validasiFormat('SPJ/{TAHUN}'));
        $this->assertStringContainsString('{NOMOR}', PenomoranService::validasiFormat('{URUT}/{NOMOR}'));
    }

    // ---------------------------------------------------------------- sidebar

    public function test_sidebar_disaring_permission_dan_route(): void
    {
        $menu = app(MenuSidebar::class);

        $judul = fn (?User $u) => collect($menu->untuk($u))->flatMap(fn ($g) => collect($g['anak'])->pluck('judul'))->all();

        $bendahara = $judul($this->buatUser('bendahara-pengeluaran', $this->unitA));
        $this->assertContains('Urusan', $bendahara);              // referensi.view + route ada
        $this->assertNotContains('Role & Permission', $bendahara); // tanpa role.view
        $this->assertContains('SPP', $bendahara);                  // punya spp.view + route ada
        $this->assertContains('SPJ', $bendahara);                  // route dibuat di langkah 12e
        $this->assertContains('Monitoring Sisa Pagu', $bendahara);    // route dibuat di langkah 13c
        $this->assertNotContains('Laporan Penatausahaan', $bendahara); // punya laporan-penatausahaan.view, route belum dibuat (13d)

        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->assertContains('Role & Permission', $judul($admin));

        $this->assertSame([], $menu->untuk(null));
        $this->assertSame([], $judul(User::factory()->create()), 'tanpa role: tidak ada menu');
    }

    public function test_sidebar_hanya_item_yang_dibuka_aktif(): void
    {
        $pimpinan = $this->buatUser('pimpinan', $this->unitA);
        $aktif = function (string $route) use ($pimpinan) {
            $this->get(route($route)); // mengisi request() dengan route yang dibuka
            app('request')->setRouteResolver(fn () => app('router')->getRoutes()->getByName($route));

            return collect(app(MenuSidebar::class)->untuk($pimpinan))->flatMap(fn ($g) => collect($g['anak'])->where('aktif', true)->pluck('judul'))->values()->all();
        };

        $this->assertSame(['Monitoring Sisa Pagu'], $aktif('monitoring.sisa-pagu'));
        $this->assertSame(['Realisasi Pendapatan'], $aktif('monitoring.realisasi-pendapatan'));
        $this->assertSame(['Urusan'], $aktif('referensi.urusan.index'));
        $this->assertSame(['Laporan Anggaran'], $aktif('laporan.anggaran.index'));
    }

    // ---------------------------------------------------------------- bantuan

    private function buatUnit(string $kode, string $nama, ?int $induk = null): int
    {
        return DB::table('unit')->insertGetId([
            'id_induk' => $induk, 'tahun_anggaran' => self::TAHUN, 'kode_unit' => $kode, 'nama_unit' => $nama,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** User + pegawai_profil + pegawai aktif di unit. */
    private function buatUser(string|array $peran, int $unit): User
    {
        $profil = DB::table('pegawai_profil')->insertGetId(['nama' => fake()->name(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pegawai')->insert([
            'id_pegawai_profil' => $profil, 'id_unit' => $unit, 'tahun_anggaran' => self::TAHUN, 'status' => 'aktif',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $user = User::factory()->create(['id_pegawai_profil' => $profil]);
        $user->assignRole((array) $peran);

        return $user;
    }

    private function buatSpj(User $pembuat): Spj
    {
        $this->actingAs($pembuat);

        return Spj::query()->create([
            'tahun_anggaran' => self::TAHUN,
            'id_unit' => $pembuat->pegawaiAktif(self::TAHUN)->id_unit,
            'jenis' => 'UP_GU',
            'periode_awal' => '2026-03-01',
            'periode_akhir' => '2026-03-31',
            'total_spj' => 0,
        ]);
    }

    private function ajukanSpj(User $bendahara): Spj
    {
        $spj = $this->buatSpj($bendahara);

        return $this->workflow->jalankan($spj, 'ajukan', user: $bendahara);
    }

    private function aturPenomoran(string $jenis, string $format = '{URUT}/SPJ/{TAHUN}', string $cakupan = 'global',
        string $diberikanSaat = 'ajukan', string $reset = 'tahunan', int $panjang = 4): void
    {
        (new Penomoran)->forceFill([
            'tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => $jenis, 'cakupan' => $cakupan, 'format_nomor' => $format,
            'panjang_urut' => $panjang, 'reset_periode' => $reset, 'diberikan_saat' => $diberikanSaat,
        ])->save();
    }

    private function buatJadwal(): int
    {
        return DB::table('jadwal')->insertGetId([
            'id_tahap' => DB::table('tahap')->where('kode', 'MURNI')->value('id'),
            'tahun_anggaran' => self::TAHUN, 'nama_jadwal' => 'Murni uji', 'status' => 'aktif',
            'waktu_mulai' => '2026-01-01', 'waktu_selesai' => '2026-12-31', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function buatAkun(): int
    {
        return DB::table('akun')->insertGetId([
            'tahun_anggaran' => self::TAHUN, 'kode_akun' => '4.1.02.01.01.0001', 'nama_akun' => 'Retribusi Pasar',
            'level' => 6, 'jenis_akun' => 'pendapatan', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function romawiBulanIni(): string
    {
        return [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][now()->month];
    }

    private function assertGagal(string $pesan, \Closure $aksi): void
    {
        try {
            $aksi();
        } catch (AturanBisnisException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());

            return;
        }

        $this->fail("Diharapkan AturanBisnisException berisi: $pesan");
    }
}
