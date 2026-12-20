<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Langkah 13a: Dashboard Penatausahaan — kartu, tugas saya per permission, grafik SP2D, cakupan unit. */
class DashboardPenatausahaanTest extends PenatausahaanTestCase
{
    private int $rekening;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00'); // kartu "SP2D terbit bulan ini" bergantung pada bulan berjalan
        $this->rekening = DB::table('rekening_skpd')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_bank' => $this->bank,
            'no_rekening' => '777', 'nama_rekening' => 'Bendahara']);
    }

    private function spp(string $status, int $nilai, string $jenis = 'LS_BARJAS', ?int $unit = null, ?int $spj = null): int
    {
        $kas = in_array($jenis, ['UP', 'GU', 'TU'], true);

        return DB::table('spp')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $unit ?? $this->unitA, 'jenis' => $jenis, 'tanggal_spp' => '2026-02-01',
            'uraian' => 'Uji', 'nilai_spp' => $nilai, 'status' => $status, 'id_pihak_ketiga' => $kas ? null : $this->pihak,
            'id_rekening_skpd' => $kas ? $this->rekening : null, 'id_spj' => $spj]);
    }

    private function spm(int $spp, string $status): int
    {
        $s = DB::table('spp')->where('id', $spp)->first();

        return DB::table('spm')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $s->id_unit, 'id_spp' => $spp, 'jenis' => $s->jenis,
            'tanggal_spm' => '2026-02-02', 'nilai_spm' => $s->nilai_spp, 'nilai_bersih' => $s->nilai_spp, 'status' => $status]);
    }

    private function sp2d(int $spm, string $status, string $tanggal): void
    {
        $nilai = DB::table('spm')->where('id', $spm)->value('nilai_spm');
        DB::table('sp2d')->insert(['tahun_anggaran' => self::TAHUN, 'id_spm' => $spm, 'id_unit_bud' => $this->unitB, 'id_rkud' => $this->rkud,
            'tanggal_sp2d' => $tanggal, 'nilai_brutto' => $nilai, 'nilai_netto' => $nilai, 'status' => $status]);
    }

    private function spj(string $status, int $nilai): int
    {
        return DB::table('spj')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => 'UP_GU', 'periode_awal' => '2026-02-01',
            'periode_akhir' => '2026-02-28', 'total_spj' => $nilai, 'status' => $status]);
    }

    private function kartu(User $user): array
    {
        return collect($this->halaman('/penatausahaan/dashboard', $user)->assertOk()->viewData('kartu'))->keyBy('kunci')
            ->map(fn ($k) => [$k['jumlah'], $k['nilai']])->all();
    }

    public function test_kartu_tugas_dan_grafik(): void
    {
        $this->spp('draft', 10000);
        $this->spp('diajukan', 20000);
        $this->spp('diverifikasi_ppk', 30000);
        $this->spp('diajukan', 99000, unit: $this->unitB);         // di luar cakupan unit A
        $this->spm($this->spp('disetujui', 40000), 'diajukan_ke_bud');
        $this->spm($this->spp('disetujui', 45000), 'draft');
        $this->spp('disetujui', 46000);                              // belum ber-SPM
        $this->sp2d($this->spm($this->spp('disetujui', 50000), 'diterima_bud'), 'diterbitkan', now()->toDateString());
        $this->sp2d($this->spm($this->spp('disetujui', 60000, 'UP'), 'diterima_bud'), 'dicairkan', '2026-01-15');
        $this->sp2d($this->spm($this->spp('disetujui', 70000), 'diterima_bud'), 'dibatalkan', now()->toDateString());
        $spjGu = $this->spj('disahkan_ppk', 15000);
        $this->spj('disahkan_ppk', 25000);
        $this->spp('draft', 15000, 'GU', spj: $spjGu);               // SPJ pertama sudah dirujuk SPP GU
        $this->spj('diajukan', 5000);

        $bendahara = $this->userUnit('bendahara-pengeluaran', $this->unitA);
        $this->assertSame([
            'spp_menunggu' => [2, '50000.00'], 'spm_menunggu' => [1, '40000.00'], 'sp2d_bulan' => [1, '50000.00'], 'spj_belum_gu' => [1, '25000.00'],
        ], $this->kartu($bendahara));

        // tugas saya mengikuti permission
        $tugas = fn (User $u) => collect($this->halaman('/penatausahaan/dashboard', $u)->viewData('tugas'))->pluck('jumlah', 'judul')->all();
        $this->assertSame(['SPP draft / ditolak perlu diajukan' => 2, 'SPJ UP/GU siap diajukan SPP GU' => 1], $tugas($bendahara));
        $this->assertSame(['SPP menunggu verifikasi' => 2, 'SPP disetujui menunggu SPM' => 1, 'SPJ menunggu pengesahan' => 1],
            $tugas($this->userUnit('ppk-skpd', $this->unitA)));
        $this->assertSame(['SPM draft menunggu tanda tangan PA/KPA' => 1], $tugas($this->pa));
        $kuasaBud = $this->userUnit('kuasa-bud', $this->unitB);
        $this->assertSame(['SPM menunggu diterima BUD' => 1, 'SPM diterima menunggu SP2D' => 1, 'SP2D terbit belum dicairkan' => 1], $tugas($kuasaBud));

        // BUD melihat semua unit; grafik hanya SP2D sah
        $this->assertSame([3, '149000.00'], $this->kartu($kuasaBud)['spp_menunggu']);
        $g = $this->halaman('/penatausahaan/dashboard', $kuasaBud)->assertSee('id="dp_tugas"', false)->viewData('grafik');
        $this->assertSame(60000.0, $g['kas'][0]);
        $this->assertSame(50000.0, $g['ls'][now()->month - 1]);

        // tanpa penatausahaan.view
        $this->halaman('/penatausahaan/dashboard', $this->operator)->assertForbidden();
    }
}
