<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Langkah 12g1: fondasi Penatausahaan Penerimaan (Permendagri 77/2020).
 *
 *  - rekening_skpd.jenis: rekening bendahara pengeluaran atau penerimaan (satu aktif per unit per jenis per TA).
 *  - tbp / tbp_rincian: Tanda Bukti Pembayaran pendapatan yang diterima Bendahara Penerimaan, per rekening
 *    pendapatan dari DPA pendapatan sah.
 *  - sts / sts_rincian: Surat Tanda Setoran ke RKUD. Jenis PENDAPATAN (dari TBP), SISA_UP / SISA_TU (pengembalian
 *    kas bendahara pengeluaran), CONTRA_POS (pengembalian belanja per rincian DPA belanja). Realisasi diakui saat
 *    STS diterima BUD (status diterima_bud).
 *  - enum dokumen_type approval_log / dokumen_penandatangan / penomoran diperluas dengan tbp & sts; peran penandatangan
 *    ditambah bendahara_penerimaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rekening_skpd', function (Blueprint $table) {
            $table->enum('jenis', ['pengeluaran', 'penerimaan'])->default('pengeluaran')->after('id_unit');
        });

        Schema::create('tbp', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');
            $table->string('nomor_tbp', 100)->nullable();
            $table->unsignedInteger('nomor_urut')->nullable();
            $table->date('tanggal_tbp');
            $table->string('nama_penyetor');
            $table->text('alamat_penyetor')->nullable();
            $table->enum('cara_bayar', ['tunai', 'bank'])->default('tunai');
            $table->text('uraian');
            $table->decimal('total', 18, 2)->default(0);
            $table->enum('status', ['draft', 'diterbitkan', 'dibatalkan'])->default('draft');
            $table->text('alasan_batal')->nullable();
            $this->audit($table);

            $table->unique(['id_unit', 'tahun_anggaran', 'nomor_tbp']);
        });

        Schema::create('tbp_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_tbp')->constrained('tbp')->cascadeOnDelete();
            $table->foreignId('id_dpa_rincian')->constrained('dpa_rincian'); // rincian DPA pendapatan
            $table->foreignId('id_akun')->constrained('akun');
            $table->text('uraian')->nullable();
            $table->decimal('nilai', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sts', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');
            $table->enum('jenis', ['PENDAPATAN', 'SISA_UP', 'SISA_TU', 'CONTRA_POS']);
            $table->string('nomor_sts', 100)->nullable();
            $table->unsignedInteger('nomor_urut')->nullable();
            $table->date('tanggal_sts');
            $table->foreignId('id_rkud')->constrained('rkud');                                 // rekening kas daerah tujuan
            $table->foreignId('id_rekening_skpd')->nullable()->constrained('rekening_skpd');   // rekening bendahara asal
            $table->text('uraian');
            $table->decimal('total', 18, 2)->default(0);
            $table->enum('status', ['draft', 'diajukan', 'diterima_bud', 'ditolak', 'dibatalkan'])->default('draft');
            $table->date('tanggal_terima')->nullable();
            $table->string('no_ref_bank', 100)->nullable();
            $table->text('alasan_tolak')->nullable();
            $this->audit($table);

            $table->unique(['id_unit', 'tahun_anggaran', 'nomor_sts']);
            $table->index(['tahun_anggaran', 'jenis', 'status']);
        });

        Schema::create('sts_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_sts')->constrained('sts')->cascadeOnDelete();
            $table->foreignId('id_tbp')->nullable()->constrained('tbp');                  // PENDAPATAN
            $table->foreignId('id_tbp_rincian')->nullable()->constrained('tbp_rincian');  // PENDAPATAN
            $table->foreignId('id_dpa_rincian')->nullable()->constrained('dpa_rincian');  // PENDAPATAN / CONTRA_POS
            $table->foreignId('id_rincian_akar')->nullable()->constrained('rka_rincian'); // CONTRA_POS
            $table->foreignId('id_akun')->nullable()->constrained('akun');                // kosong untuk SISA_UP / SISA_TU
            $table->text('uraian')->nullable();
            $table->decimal('nilai', 18, 2)->default(0);
            $table->timestamps();

            $table->index('id_rincian_akar');
        });

        DB::statement("ALTER TABLE approval_log MODIFY dokumen_type ENUM('sub_keg_bl','rka_pendapatan','rka_pembiayaan','dpa','spd','spp','spm','sp2d','spj','tbp','sts') NOT NULL");
        DB::statement("ALTER TABLE dokumen_penandatangan MODIFY dokumen_type ENUM('spd','spp','spm','sp2d','spj','tbp','sts') NOT NULL");
        DB::statement("ALTER TABLE dokumen_penandatangan MODIFY peran ENUM('bendahara','pptk','kpa_pa','ppk_skpd','kuasa_bud','bud','bendahara_penerimaan') NOT NULL");
        DB::statement("ALTER TABLE penomoran MODIFY jenis_dokumen ENUM('spd','spp','spm','sp2d','spj','tbp','sts') NOT NULL");
    }

    public function down(): void
    {
        DB::table('approval_log')->whereIn('dokumen_type', ['tbp', 'sts'])->delete();
        DB::table('dokumen_penandatangan')->whereIn('dokumen_type', ['tbp', 'sts'])->orWhere('peran', 'bendahara_penerimaan')->delete();
        DB::table('penomoran')->whereIn('jenis_dokumen', ['tbp', 'sts'])->delete();
        DB::statement("ALTER TABLE penomoran MODIFY jenis_dokumen ENUM('spd','spp','spm','sp2d','spj') NOT NULL");
        DB::statement("ALTER TABLE dokumen_penandatangan MODIFY peran ENUM('bendahara','pptk','kpa_pa','ppk_skpd','kuasa_bud','bud') NOT NULL");
        DB::statement("ALTER TABLE dokumen_penandatangan MODIFY dokumen_type ENUM('spd','spp','spm','sp2d','spj') NOT NULL");
        DB::statement("ALTER TABLE approval_log MODIFY dokumen_type ENUM('sub_keg_bl','rka_pendapatan','rka_pembiayaan','dpa','spd','spp','spm','sp2d','spj') NOT NULL");

        Schema::dropIfExists('sts_rincian');
        Schema::dropIfExists('sts');
        Schema::dropIfExists('tbp_rincian');
        Schema::dropIfExists('tbp');
        Schema::table('rekening_skpd', fn (Blueprint $table) => $table->dropColumn('jenis'));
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
