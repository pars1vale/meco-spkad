<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Renja / Sub Kegiatan Belanja per jadwal (menggantikan data_sub_keg_bl, data_dana_sub_keg,
 * data_lokasi_sub_keg, data_sub_keg_indikator).
 * Satu baris per (jadwal, unit, sub_kegiatan); versi jadwal berikutnya menunjuk id_sub_keg_bl_asal.
 * pagu_rincian = cache SUM(rka_rincian.total_harga), diperbarui di service dengan lockForUpdate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_keg_bl', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');
            $table->foreignId('id_sub_kegiatan')->constrained('sub_kegiatan');
            $table->foreignId('id_sub_keg_bl_asal')->nullable()->constrained('sub_keg_bl');
            $table->unsignedTinyInteger('waktu_pelaksanaan_start')->nullable(); // bulan 1-12
            $table->unsignedTinyInteger('waktu_pelaksanaan_finish')->nullable();
            $table->decimal('pagu_indikatif', 18, 2)->default(0); // input TAPD
            $table->decimal('pagu_rincian', 18, 2)->default(0);   // cache SUM rincian
            $table->decimal('pagu_tahun_lalu', 18, 2)->default(0);
            $table->decimal('pagu_tahun_depan', 18, 2)->default(0);
            $table->decimal('pagu_2tahun_depan', 18, 2)->default(0);
            $table->string('kode_bl', 50)->nullable();
            $table->string('kode_sub_bl', 50)->nullable();
            $table->enum('status', ['draft', 'diajukan', 'verifikasi_tapd', 'divalidasi', 'ditetapkan', 'dikunci', 'ditolak'])
                ->default('draft');
            $table->boolean('active')->default(true);
            $this->audit($table);

            $table->unique(['id_jadwal', 'id_unit', 'id_sub_kegiatan'], 'uq_subkegbl_jadwal_unit_subkeg');
            $table->foreign(['id_jadwal', 'tahun_anggaran'], 'fk_subkegbl_jadwal')
                ->references(['id', 'tahun_anggaran'])->on('jadwal');
        });

        Schema::create('sub_keg_bl_indikator', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_sub_keg_bl')->constrained('sub_keg_bl')->cascadeOnDelete();
            $table->enum('jenis', ['capaian_program', 'keluaran_kegiatan', 'hasil_kegiatan', 'keluaran_subkegiatan']);
            $table->text('uraian');
            $table->foreignId('id_satuan')->nullable()->constrained('satuan');
            $table->string('target', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('sub_keg_bl_lokasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_sub_keg_bl')->constrained('sub_keg_bl')->cascadeOnDelete();
            $table->foreignId('id_wilayah')->constrained('wilayah'); // level wilayah terdalam
            $table->timestamps();

            $table->unique(['id_sub_keg_bl', 'id_wilayah']);
        });

        Schema::create('sub_keg_bl_sumberdana', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_sub_keg_bl')->constrained('sub_keg_bl')->cascadeOnDelete();
            $table->foreignId('id_sumber_dana')->constrained('sumber_dana');
            $table->decimal('nominal', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['id_sub_keg_bl', 'id_sumber_dana']);
        });

        Schema::create('sub_keg_bl_label', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_sub_keg_bl')->constrained('sub_keg_bl')->cascadeOnDelete();
            $table->foreignId('id_label_prioritas')->constrained('label_prioritas');
            $table->timestamps();

            $table->unique(['id_sub_keg_bl', 'id_label_prioritas']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_keg_bl_label');
        Schema::dropIfExists('sub_keg_bl_sumberdana');
        Schema::dropIfExists('sub_keg_bl_lokasi');
        Schema::dropIfExists('sub_keg_bl_indikator');
        Schema::dropIfExists('sub_keg_bl');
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
