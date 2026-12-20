<?php

namespace Tests\Feature\Penatausahaan;

use App\Models\Penatausahaan\PenerimaanPembiayaan;
use App\Services\Sistem\DokumenWorkflowService;
use App\Services\Sistem\PenomoranService;
use App\Services\Sistem\PenomoranTemplateService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/** Langkah 12h1: fondasi Penatausahaan Pembiayaan — skema, SPP LS_PEMBIAYAAN, penomoran, alur, permission. */
class PembiayaanFondasiTest extends PenatausahaanTestCase
{
    public function test_fondasi_pembiayaan(): void
    {
        $this->assertTrue(Schema::hasColumns('penerimaan_pembiayaan', ['id_dpa_rincian', 'id_rkud', 'nilai', 'dasar_jenis', 'dasar_nomor', 'dasar_tanggal', 'status', 'alasan']));
        $this->assertTrue(Schema::hasColumns('spp', ['dasar_jenis', 'dasar_nomor', 'dasar_tanggal']));

        // SPP & SPM menerima jenis LS_PEMBIAYAAN; penerima pihak ketiga wajib seperti LS lainnya
        $spp = ['tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitB, 'jenis' => 'LS_PEMBIAYAAN', 'tanggal_spp' => '2026-03-01', 'uraian' => 'Penyertaan modal BUMD'];
        try {
            DB::table('spp')->insert($spp);
            $this->fail('SPP LS_PEMBIAYAAN tanpa pihak ketiga seharusnya ditolak constraint.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('ck_spp_ls_pihak_ketiga', $e->getMessage());
        }
        $id = DB::table('spp')->insertGetId($spp + ['id_pihak_ketiga' => $this->pihak, 'dasar_jenis' => 'Perda', 'dasar_nomor' => '5 Tahun 2025', 'dasar_tanggal' => '2025-11-01']);
        $this->assertSame('LS_PEMBIAYAAN', DB::table('spp')->where('id', $id)->value('jenis'));
        DB::table('spm')->insert(['id_spp' => $id, 'tahun_anggaran' => self::TAHUN, 'id_unit' => $this->unitB, 'jenis' => 'LS_PEMBIAYAAN', 'tanggal_spm' => '2026-03-02', 'nilai_spm' => 0]);

        // penomoran, morph map & alur
        $this->assertTrue(PenomoranService::mendukung('penerimaan_pembiayaan'));
        $this->assertSame('Penerimaan Pembiayaan', PenomoranTemplateService::JENIS['penerimaan_pembiayaan']);
        $this->assertSame('penerimaan_pembiayaan', (new PenerimaanPembiayaan)->getMorphClass());
        $alur = app(DokumenWorkflowService::class)->definisi('penerimaan_pembiayaan');
        $this->assertSame(['ajukan', 'sahkan', 'tolak', 'batal'], array_keys($alur['aksi']));
        $this->assertTrue($alur['aksi']['sahkan']['pisah_tugas']);

        // permission: Kuasa BUD mencatat, BUD mengesahkan
        $this->assertTrue(Role::findByName('kuasa-bud')->hasPermissionTo('penerimaan-pembiayaan.ajukan'));
        $this->assertFalse(Role::findByName('kuasa-bud')->hasPermissionTo('penerimaan-pembiayaan.sahkan'));
        $this->assertTrue(Role::findByName('bud')->hasPermissionTo('penerimaan-pembiayaan.sahkan'));
        $this->assertTrue(Role::findByName('pimpinan')->hasPermissionTo('monitoring-pembiayaan.view'));
    }
}
