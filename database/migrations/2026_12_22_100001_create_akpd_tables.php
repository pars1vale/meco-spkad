<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Langkah 12i1: Anggaran Kas Pemerintah Daerah (AKPD), acuan SIPD-RI.
 *
 *  - akpd: satu per jadwal (DPA aktif) × SKPD (unit tanpa induk) × jenis. Lahir saat Kuasa BUD / BUD membuka AKPD
 *    SKPD itu (status dibuka), lalu dikunci dan divalidasi BUD. Belum ada baris = belum dibuka.
 *  - akpd_rincian: rencana kas per rincian DPA × bulan. Saat dibuka disalin dari RAK penetapan (rak_rincian lewat
 *    dpa_rincian.id_rincian_asal); RAK sendiri tidak diubah sehingga tetap menjadi arsip penetapan.
 *  - enum approval_log.dokumen_type ditambah akpd.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('akpd', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit'); // SKPD (unit tanpa induk); mencakup sub unitnya
            $table->enum('jenis', ['belanja', 'pendapatan', 'pembiayaan'])->default('belanja');
            $table->enum('status', ['dibuka', 'dikunci', 'divalidasi'])->default('dibuka');
            $table->text('alasan')->nullable(); // alasan buka ulang / batal validasi terakhir
            $this->audit($table);

            $table->foreign(['id_jadwal', 'tahun_anggaran'], 'fk_akpd_jadwal')->references(['id', 'tahun_anggaran'])->on('jadwal');
            $table->unique(['id_jadwal', 'id_unit', 'jenis']);
        });

        Schema::create('akpd_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_akpd')->constrained('akpd')->cascadeOnDelete();
            $table->foreignId('id_dpa_rincian')->constrained('dpa_rincian');
            $table->unsignedTinyInteger('bulan');
            $table->decimal('nilai', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['id_akpd', 'id_dpa_rincian', 'bulan']);
            $table->index('id_dpa_rincian');
        });
        DB::statement('ALTER TABLE akpd_rincian ADD CONSTRAINT ck_akpd_rincian_bulan CHECK (bulan BETWEEN 1 AND 12)');

        DB::statement("ALTER TABLE approval_log MODIFY dokumen_type ENUM('sub_keg_bl','rka_pendapatan','rka_pembiayaan','dpa','spd','spp','spm','sp2d','spj','tbp','sts','akpd') NOT NULL");
    }

    public function down(): void
    {
        DB::table('approval_log')->where('dokumen_type', 'akpd')->delete();
        DB::statement("ALTER TABLE approval_log MODIFY dokumen_type ENUM('sub_keg_bl','rka_pendapatan','rka_pembiayaan','dpa','spd','spp','spm','sp2d','spj','tbp','sts') NOT NULL");
        Schema::dropIfExists('akpd_rincian');
        Schema::dropIfExists('akpd');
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
