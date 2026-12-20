<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Sistem\Penomoran;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Langkah 12e: SPJ — header, bukti per rincian DPA (sisa pagu & kas bendahara), ajukan, tolak, sahkan (PPK-SKPD). */
class SpjTest extends PenatausahaanTestCase
{
    private User $bendaharaA;

    private User $ppkA;

    private int $rekening;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bendaharaA = $this->userUnit('bendahara-pengeluaran', $this->unitA);
        $this->ppkA = $this->userUnit('ppk-skpd', $this->unitA);
        $this->siapSpd();
        Penomoran::query()->create(['tahun_anggaran' => self::TAHUN, 'jenis_dokumen' => 'spj', 'cakupan' => 'global', 'format_nomor' => '{URUT}/SPJ-{JENIS}/{TAHUN}',
            'panjang_urut' => 3, 'reset_periode' => 'tahunan', 'diberikan_saat' => 'ajukan']);
        $this->rekening = DB::table('rekening_skpd')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_bank' => $this->bank,
            'no_rekening' => '777', 'nama_rekening' => 'Bendahara Disdik']);
        $this->sp2dKas('UP', 500000);
    }

    /** SPP (UP/GU/TU) → SPM → SP2D terbit, langsung lewat DB: mengisi kas bendahara. */
    private function sp2dKas(string $jenis, int $nilai, ?int $spj = null, string $status = 'diterbitkan'): int
    {
        $spp = DB::table('spp')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'jenis' => $jenis, 'tanggal_spp' => '2026-01-10',
            'uraian' => "SPP $jenis", 'nilai_spp' => $nilai, 'status' => 'disetujui', 'id_rekening_skpd' => $this->rekening, 'id_spj' => $spj]);
        $spm = DB::table('spm')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitA, 'id_spp' => $spp, 'jenis' => $jenis,
            'tanggal_spm' => '2026-01-11', 'nilai_spm' => $nilai, 'nilai_bersih' => $nilai, 'status' => 'diterima_bud']);

        return DB::table('sp2d')->insertGetId(['tahun_anggaran' => self::TAHUN, 'id_spm' => $spm, 'id_unit_bud' => $this->unitB, 'id_rkud' => $this->rkud,
            'id_rekening_skpd' => $this->rekening, 'tanggal_sp2d' => '2026-01-12', 'nilai_brutto' => $nilai, 'nilai_netto' => $nilai, 'status' => $status]);
    }

    private function buatSpj(string $jenis = 'UP_GU', array $data = [], ?User $user = null)
    {
        return $this->kirim('POST', '/penatausahaan/spj', $data + ['id_unit' => $this->unitA, 'jenis' => $jenis, 'periode_awal' => '2026-02-01',
            'periode_akhir' => '2026-02-28'], $user ?? $this->bendaharaA);
    }

    private function bukti(int $spj, array $baris, ?User $user = null)
    {
        return $this->kirim('PUT', "/penatausahaan/spj/$spj/rincian", ['baris' => array_map(fn ($b) => $b + ['id_dpa_rincian' => $this->dpaRincian,
            'tanggal_bukti' => '2026-02-15', 'nomor_bukti' => 'BKT-1', 'uraian' => 'Konsumsi rapat'], $baris)], $user ?? $this->bendaharaA);
    }

    private function aksi(int $spj, string $aksi, User $user, array $data = [])
    {
        return $this->kirim('POST', "/penatausahaan/spj/$spj/aksi/$aksi", $data, $user);
    }

    private function posisi(): array
    {
        return $this->kirim('GET', '/penatausahaan/sisa-pagu/rincian?unit='.$this->unitA, user: $this->bendaharaA)->json('data.0');
    }

    public function test_header_dan_bukti(): void
    {
        // header: hak, cakupan unit, periode
        $this->buatSpj(user: $this->ppkA)->assertForbidden();
        $this->buatSpj(data: ['id_unit' => $this->unitB])->assertUnprocessable()->assertJsonPath('message', 'Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        $this->buatSpj(data: ['periode_akhir' => '2027-01-05'])->assertUnprocessable()->assertJsonPath('message', 'Periode SPJ harus dalam TA 2026.');
        $this->buatSpj(data: ['periode_awal' => '2026-03-01'])->assertUnprocessable()->assertJsonPath('message', 'Awal periode SPJ tidak boleh setelah akhir periode.');
        $id = $this->buatSpj()->assertCreated()->json('id');
        $this->assertDatabaseHas('spj', ['id' => $id, 'id_unit' => $this->unitA, 'jenis' => 'UP_GU', 'status' => 'draft', 'total_spj' => 0, 'nomor_spj' => null]);

        // bukti: periode, pihak ketiga aktif, sisa pagu, kas bendahara
        $this->bukti($id, [['nilai' => 1000, 'tanggal_bukti' => '2026-03-01']])->assertUnprocessable()
            ->assertJsonPath('message', 'Tanggal bukti BKT-1 harus dalam periode SPJ (01-02-2026 s.d. 28-02-2026).');
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['active' => false]);
        $this->bukti($id, [['nilai' => 1000, 'id_pihak_ketiga' => $this->pihak]])->assertUnprocessable()
            ->assertJsonPath('message', 'Pihak ketiga pada bukti tidak ditemukan atau sudah nonaktif.');
        DB::table('pihak_ketiga')->where('id', $this->pihak)->update(['active' => true]);
        $this->bukti($id, [['nilai' => 600000], ['nilai' => 400000, 'nomor_bukti' => 'BKT-2']])->assertUnprocessable()
            ->assertJsonPath('message', fn ($p) => str_contains($p, 'melebihi sisa pagu Rp 999.000,00'));
        $this->bukti($id, [['nilai' => 600000]])->assertUnprocessable()
            ->assertJsonPath('message', 'Total SPJ Rp 600.000,00 melebihi kas UP/GU bendahara yang tersedia Rp 500.000,00 (SP2D 500.000,00 − SPJ lain 0,00).');

        // dua bukti pada rincian yang sama
        $this->bukti($id, [['nilai' => 100000, 'id_pihak_ketiga' => $this->pihak], ['nilai' => 50000, 'nomor_bukti' => 'BKT-2', 'tanggal_bukti' => '2026-02-20']])->assertOk();
        $this->assertDatabaseHas('spj', ['id' => $id, 'total_spj' => 150000]);
        $this->assertSame(2, DB::table('spj_rincian')->where('id_spj', $id)->count());
        $this->assertSame(['0.00', '150000.00', '849000.00'], [$this->posisi()['realisasi'], $this->posisi()['outstanding'], $this->posisi()['sisa']]);

        // periode tidak dapat dipersempit melewati bukti; unit & jenis terkunci
        $this->kirim('PUT', "/penatausahaan/spj/$id", ['periode_awal' => '2026-02-16', 'periode_akhir' => '2026-02-28'], $this->bendaharaA)->assertUnprocessable()
            ->assertJsonPath('message', '1 bukti bertanggal di luar periode baru; ubah tanggal buktinya terlebih dahulu.');
        $this->kirim('PUT', "/penatausahaan/spj/$id", ['jenis' => 'TU', 'periode_awal' => '2026-02-01', 'periode_akhir' => '2026-02-27'], $this->bendaharaA)->assertOk();
        $this->assertDatabaseHas('spj', ['id' => $id, 'jenis' => 'UP_GU', 'periode_akhir' => '2026-02-27']);

        // halaman & daftar, dibatasi cakupan unit
        $this->halaman('/penatausahaan/spj', $this->bendaharaA)->assertOk()->assertSee('id="spj_info"', false);
        $this->kirim('GET', '/penatausahaan/spj/data?draw=1&start=0&length=10', user: $this->ppkA)
            ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.rincian_count', 2)->assertJsonPath('data.0.status_teks', 'Draft');
        $this->kirim('GET', '/penatausahaan/spj/data?draw=1&start=0&length=10', user: $this->userUnit('bendahara-pengeluaran', $this->unitB))->assertJsonPath('recordsTotal', 0);
        $this->halaman("/penatausahaan/spj/$id/rincian", $this->bendaharaA)->assertOk()->assertSee('id="spj_lolos"', false)->assertSee('id="spj_ajukan"', false)
            ->assertSee('id="spj_simpan"', false)->assertSee('SP2D UP Rp 500.000,00 − SPJ lain Rp 0,00');

        // hapus draft tanpa nomor
        $this->kirim('DELETE', "/penatausahaan/spj/$id", user: $this->bendaharaA)->assertOk();
        $this->assertSoftDeleted('spj', ['id' => $id]);
    }

    public function test_ajukan_tolak_sahkan_dan_kas(): void
    {
        $id = $this->buatSpj()->json('id');
        $this->aksi($id, 'ajukan', $this->bendaharaA)->assertUnprocessable()->assertJsonPath('message', 'SPJ belum dapat diajukan: Bukti SPJ belum diisi.');
        $this->bukti($id, [['nilai' => 150000]])->assertOk();

        // ajukan → nomor; tolak (alasan wajib) → perbaiki → ajukan ulang
        $this->aksi($id, 'ajukan', $this->bendaharaA)->assertOk();
        $this->assertDatabaseHas('spj', ['id' => $id, 'status' => 'diajukan', 'nomor_spj' => '001/SPJ-UP_GU/2026']);
        $this->bukti($id, [['nilai' => 1000]])->assertUnprocessable();
        $this->aksi($id, 'sahkan', $this->bendaharaA)->assertUnprocessable()->assertJsonPath('message', 'Anda tidak memiliki hak untuk aksi "sahkan".');
        $this->halaman('/penatausahaan/spj/pengesahan', $this->ppkA)->assertOk();
        $this->halaman('/penatausahaan/spj/pengesahan', $this->bendaharaA)->assertForbidden();
        $this->kirim('GET', '/penatausahaan/spj/pengesahan/data?draw=1&start=0&length=10&filter[status]=diajukan', user: $this->ppkA)
            ->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0._aksi.sahkan', route('penatausahaan.spj.aksi', [$id, 'sahkan']));
        $this->aksi($id, 'tolak', $this->ppkA)->assertUnprocessable()->assertJsonPath('message', 'Alasan wajib diisi.');
        $this->aksi($id, 'tolak', $this->ppkA, ['alasan' => 'Bukti kurang kuitansi'])->assertOk();
        $this->halaman("/penatausahaan/spj/$id/rincian", $this->bendaharaA)->assertSee('Alasan ditolak: Bukti kurang kuitansi');
        $this->bukti($id, [['nilai' => 100000], ['nilai' => 50000, 'nomor_bukti' => 'BKT-2']])->assertOk();
        $this->aksi($id, 'ajukan', $this->bendaharaA)->assertOk();
        $this->assertDatabaseHas('spj', ['id' => $id, 'nomor_spj' => '001/SPJ-UP_GU/2026']);

        // sahkan: aturan diperiksa ulang, tanggal pengesahan, realisasi
        DB::table('sp2d')->update(['status' => 'dibatalkan']);
        $this->aksi($id, 'sahkan', $this->ppkA)->assertUnprocessable()
            ->assertJsonPath('message', fn ($p) => str_starts_with($p, 'SPJ belum dapat disahkan: Total SPJ Rp 150.000,00 melebihi kas UP/GU'));
        DB::table('sp2d')->update(['status' => 'diterbitkan']);
        $this->aksi($id, 'sahkan', $this->ppkA)->assertOk();
        $this->assertDatabaseHas('spj', ['id' => $id, 'status' => 'disahkan_ppk', 'tanggal_pengesahan' => now()->toDateString()]);
        $this->assertSame(['150000.00', '0.00'], [$this->posisi()['realisasi_spj'], $this->posisi()['outstanding']]);
        $this->kirim('PUT', "/penatausahaan/spj/$id", ['periode_awal' => '2026-02-01', 'periode_akhir' => '2026-02-28'], $this->bendaharaA)->assertUnprocessable();
        $this->assertSame(['ajukan', 'tolak', 'ajukan', 'sahkan'], DB::table('approval_log')->where('dokumen_type', 'spj')->where('dokumen_id', $id)->orderBy('id')->pluck('langkah')->all());

        // kas UP berputar: SPJ belum diganti mengurangi kas; SP2D GU atas SPJ itu memulihkannya
        $this->halaman("/penatausahaan/spj/$id/rincian", $this->bendaharaA)->assertSee('id="spj_belum_gu"', false);
        $this->kirim('GET', '/penatausahaan/spp/opsi-spj?filter[unit]='.$this->unitA, user: $this->bendaharaA)->assertJsonPath('results.0.id', $id);
        $kedua = $this->buatSpj(data: ['periode_awal' => '2026-03-01', 'periode_akhir' => '2026-03-31'])->json('id');
        $this->bukti($kedua, [['nilai' => 400000, 'tanggal_bukti' => '2026-03-10']])->assertUnprocessable()
            ->assertJsonPath('message', 'Total SPJ Rp 400.000,00 melebihi kas UP/GU bendahara yang tersedia Rp 350.000,00 (SP2D 500.000,00 − SPJ lain 150.000,00).');
        $this->sp2dKas('GU', 150000, $id);
        $this->bukti($kedua, [['nilai' => 400000, 'tanggal_bukti' => '2026-03-10']])->assertOk();
        $this->halaman("/penatausahaan/spj/$id/rincian", $this->bendaharaA)->assertSee('id="spj_spp_gu"', false);
    }

    public function test_spj_tu_dibatasi_sp2d_tu(): void
    {
        $id = $this->buatSpj('TU')->assertCreated()->json('id');
        $this->bukti($id, [['nilai' => 10000]])->assertUnprocessable()
            ->assertJsonPath('message', 'Total SPJ Rp 10.000,00 melebihi kas TU bendahara yang tersedia Rp 0,00 (SP2D 0,00 − SPJ lain 0,00).');
        $this->sp2dKas('TU', 200000);
        $this->bukti($id, [['nilai' => 200000]])->assertOk();
        $this->aksi($id, 'ajukan', $this->bendaharaA)->assertOk();
        $this->assertDatabaseHas('spj', ['id' => $id, 'nomor_spj' => '001/SPJ-TU/2026']);
        $this->aksi($id, 'sahkan', $this->ppkA)->assertOk();
        // SPJ TU tidak ditawarkan sebagai dasar SPP GU
        $this->kirim('GET', '/penatausahaan/spp/opsi-spj?filter[unit]='.$this->unitA, user: $this->bendaharaA)->assertJsonCount(0, 'results');
    }
}
