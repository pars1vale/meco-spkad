<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Langkah 12h1: fondasi Penatausahaan Pembiayaan (Permendagri 77/2020, keputusan 21-12-2026).
 *
 *  - penerimaan_pembiayaan: penerimaan pembiayaan (akun 6.1, termasuk SiLPA) per rekening DPA pembiayaan sah unit
 *    SKPKD. Dicatat Kuasa BUD, disahkan BUD; realisasi diakui saat disahkan. Dokumen dasar wajib (dicek service).
 *  - spp.jenis & spm.jenis + LS_PEMBIAYAAN: pengeluaran pembiayaan (akun 6.2) lewat SPP → SPM → SP2D LS unit SKPKD; penerima
 *    pihak ketiga wajib (constraint diperluas). Kolom dokumen dasar SPP (wajib untuk LS_PEMBIAYAAN, dicek service).
 *  - enum approval_log / penomoran / dokumen_penandatangan + penerimaan_pembiayaan.
 */
return new class extends Migration
{
    private const LS_LAMA = "'LS_GAJI','LS_BARJAS','LS_LAINNYA'";

    public function up(): void
    {
        Schema::create('penerimaan_pembiayaan', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');                 // unit pemilik DPA pembiayaan (SKPKD)
            $table->foreignId('id_dpa_rincian')->constrained('dpa_rincian');   // rincian DPA pembiayaan (akun 6.1)
            $table->foreignId('id_akun')->constrained('akun');
            $table->string('nomor', 100)->nullable();
            $table->unsignedInteger('nomor_urut')->nullable();
            $table->date('tanggal');                                           // tanggal dana masuk RKUD
            $table->foreignId('id_rkud')->constrained('rkud');
            $table->string('no_ref_bank', 100)->nullable();
            $table->text('uraian');
            $table->decimal('nilai', 18, 2)->default(0);
            $table->string('dasar_jenis', 100)->nullable();                    // mis. Perda, perjanjian pinjaman, LHP BPK
            $table->string('dasar_nomor', 100)->nullable();
            $table->date('dasar_tanggal')->nullable();
            $table->enum('status', ['draft', 'diajukan', 'disahkan', 'ditolak', 'dibatalkan'])->default('draft');
            $table->text('alasan')->nullable();                                // alasan tolak / batal terakhir
            $this->audit($table);

            $table->unique(['id_unit', 'tahun_anggaran', 'nomor'], 'uq_penerimaan_pembiayaan_nomor');
            $table->index(['tahun_anggaran', 'status']);
        });

        DB::statement('ALTER TABLE spp DROP CONSTRAINT ck_spp_ls_pihak_ketiga');
        DB::statement("ALTER TABLE spp MODIFY jenis ENUM('UP','GU','TU',".self::LS_LAMA.",'LS_PEMBIAYAAN') NOT NULL");
        DB::statement('ALTER TABLE spp ADD CONSTRAINT ck_spp_ls_pihak_ketiga CHECK (jenis NOT IN ('.self::LS_LAMA.",'LS_PEMBIAYAAN') OR id_pihak_ketiga IS NOT NULL)");
        DB::statement("ALTER TABLE spm MODIFY jenis ENUM('UP','GU','TU',".self::LS_LAMA.",'LS_PEMBIAYAAN') NOT NULL");
        Schema::table('spp', function (Blueprint $table) {
            $table->string('dasar_jenis', 100)->nullable()->after('id_rekening_skpd');
            $table->string('dasar_nomor', 100)->nullable()->after('dasar_jenis');
            $table->date('dasar_tanggal')->nullable()->after('dasar_nomor');
        });

        DB::statement("ALTER TABLE approval_log MODIFY dokumen_type ENUM('sub_keg_bl','rka_pendapatan','rka_pembiayaan','dpa','spd','spp','spm','sp2d','spj','tbp','sts','akpd','penerimaan_pembiayaan') NOT NULL");
        DB::statement("ALTER TABLE dokumen_penandatangan MODIFY dokumen_type ENUM('spd','spp','spm','sp2d','spj','tbp','sts','penerimaan_pembiayaan') NOT NULL");
        DB::statement("ALTER TABLE penomoran MODIFY jenis_dokumen ENUM('spd','spp','spm','sp2d','spj','tbp','sts','penerimaan_pembiayaan') NOT NULL");
    }

    public function down(): void
    {
        DB::table('approval_log')->where('dokumen_type', 'penerimaan_pembiayaan')->delete();
        DB::table('dokumen_penandatangan')->where('dokumen_type', 'penerimaan_pembiayaan')->delete();
        DB::table('penomoran')->where('jenis_dokumen', 'penerimaan_pembiayaan')->delete();
        DB::statement("ALTER TABLE penomoran MODIFY jenis_dokumen ENUM('spd','spp','spm','sp2d','spj','tbp','sts') NOT NULL");
        DB::statement("ALTER TABLE dokumen_penandatangan MODIFY dokumen_type ENUM('spd','spp','spm','sp2d','spj','tbp','sts') NOT NULL");
        DB::statement("ALTER TABLE approval_log MODIFY dokumen_type ENUM('sub_keg_bl','rka_pendapatan','rka_pembiayaan','dpa','spd','spp','spm','sp2d','spj','tbp','sts','akpd') NOT NULL");

        Schema::table('spp', fn (Blueprint $table) => $table->dropColumn(['dasar_jenis', 'dasar_nomor', 'dasar_tanggal']));
        DB::statement('ALTER TABLE spp DROP CONSTRAINT ck_spp_ls_pihak_ketiga');
        DB::statement("ALTER TABLE spp MODIFY jenis ENUM('UP','GU','TU',".self::LS_LAMA.') NOT NULL');
        DB::statement("ALTER TABLE spm MODIFY jenis ENUM('UP','GU','TU',".self::LS_LAMA.') NOT NULL');
        DB::statement('ALTER TABLE spp ADD CONSTRAINT ck_spp_ls_pihak_ketiga CHECK (jenis NOT IN ('.self::LS_LAMA.') OR id_pihak_ketiga IS NOT NULL)');

        Schema::dropIfExists('penerimaan_pembiayaan');
    }

    private function audit(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamps();
        $table->softDeletes();
    }
};
