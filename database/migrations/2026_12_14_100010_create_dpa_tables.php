<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DPA (snapshot hasil penetapan RKA) - batas antara penganggaran dan penatausahaan.
 * dpa_rincian membawa id_rincian_akar & id_sumberdana_subkeg agar realisasi tidak putus antar versi
 * (murni, pergeseran, perubahan) dan bisa ditelusuri per sumber dana.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dpa', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit'); // level induk (SKPD)
            $table->foreignId('id_sub_keg_bl')->nullable()->constrained('sub_keg_bl'); // wajib untuk belanja
            $table->enum('jenis', ['pendapatan', 'belanja', 'pembiayaan']);
            $table->string('nomor_dpa', 100)->nullable();
            $table->date('tanggal')->nullable();
            $table->decimal('total_anggaran', 18, 2)->default(0);
            $table->enum('status', ['draft', 'diajukan', 'verifikasi_tapd', 'disahkan_bud', 'dikunci'])->default('draft');
            $table->string('ttd_nama')->nullable(); // snapshot penandatangan
            $table->string('ttd_nip', 30)->nullable();
            $table->string('ttd_jabatan')->nullable();
            $table->date('ttd_tanggal')->nullable();
            $this->audit($table);

            $table->foreign(['id_jadwal', 'tahun_anggaran'], 'fk_dpa_jadwal')
                ->references(['id', 'tahun_anggaran'])->on('jadwal');
            $table->index(['id_jadwal', 'id_unit', 'jenis']);
        });
        DB::statement("ALTER TABLE dpa ADD CONSTRAINT ck_dpa_belanja_subkeg CHECK (jenis <> 'belanja' OR id_sub_keg_bl IS NOT NULL)");

        Schema::create('dpa_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_dpa')->constrained('dpa')->cascadeOnDelete();
            $table->foreignId('id_rincian_asal')->nullable()->constrained('rka_rincian');
            $table->foreignId('id_rincian_akar')->nullable()->constrained('rka_rincian');
            $table->foreignId('id_sumberdana_subkeg')->nullable()->constrained('sub_keg_bl_sumberdana');
            $table->foreignId('id_rka_pendapatan')->nullable()->constrained('rka_pendapatan');
            $table->foreignId('id_rka_pembiayaan')->nullable()->constrained('rka_pembiayaan');
            $table->foreignId('id_akun')->constrained('akun');
            $table->foreignId('id_satuan')->nullable()->constrained('satuan');
            $table->text('uraian');
            $table->text('spesifikasi')->nullable();
            $table->decimal('volume_total', 18, 4)->default(0);
            $table->decimal('harga_satuan', 18, 2)->default(0);
            $table->decimal('ppn_persen', 5, 2)->default(0);
            $table->decimal('total_harga', 18, 2)->default(0);
            $table->unsignedInteger('urutan')->default(0);
            $table->timestamps();

            $table->index('id_rincian_akar');
        });
        // tepat satu sumber terisi: rincian belanja / pendapatan / pembiayaan
        DB::statement('ALTER TABLE dpa_rincian ADD CONSTRAINT ck_dpa_rincian_satu_sumber CHECK ('
            .'(id_rincian_asal IS NOT NULL) + (id_rka_pendapatan IS NOT NULL) + (id_rka_pembiayaan IS NOT NULL) = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('dpa_rincian');
        Schema::dropIfExists('dpa');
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
