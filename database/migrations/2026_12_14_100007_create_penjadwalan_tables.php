<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penjadwalan terpadu (menggantikan tahap_penjadwalan, sub_tahap_penjadwalan, jadwal_rkpd, jadwal_penganggaran).
 * Flag allow_* hanya menggerbang input penganggaran, BUKAN SPP/SPM/SP2D.
 * is_dpa_aktif menandai jadwal yang DPA-nya dipakai penatausahaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tahap', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama_tahap');
            $table->enum('modul', ['RKPD', 'RENJA', 'ANGGARAN', 'PENATAUSAHAAN']);
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->boolean('default_allow_sub_kegiatan')->default(false);
            $table->boolean('default_allow_rincian_belanja')->default(false);
            $table->boolean('default_allow_rak')->default(false);
            $table->timestamps();
        });

        Schema::create('sub_tahap', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_tahap')->constrained('tahap')->cascadeOnDelete();
            $table->string('nama_sub_tahap');
            $table->timestamps();
        });

        Schema::create('periode_rpjmd', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_awal');
            $table->unsignedSmallInteger('tahun_akhir');
            $table->timestamps();
        });

        Schema::create('jadwal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_tahap')->constrained('tahap');
            $table->foreignId('id_sub_tahap')->nullable()->constrained('sub_tahap');
            $table->foreignId('id_periode_rpjmd')->nullable()->constrained('periode_rpjmd');
            $table->foreignId('id_jadwal_sumber')->nullable()->constrained('jadwal'); // jadwal asal yang disalin
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->string('nama_jadwal');
            $table->string('metode_penyusunan', 50)->nullable();
            $table->dateTime('waktu_mulai');
            $table->dateTime('waktu_selesai');
            $table->enum('status', ['draft', 'aktif', 'ditutup', 'dikunci'])->default('draft');
            $table->boolean('allow_sub_kegiatan')->default(false);
            $table->boolean('allow_rincian_belanja')->default(false);
            $table->boolean('allow_rak')->default(false);
            $table->boolean('is_dpa_aktif')->default(false);
            $this->audit($table);

            // target composite FK (id_jadwal, tahun_anggaran) dari sub_keg_bl, dpa, spd
            $table->unique(['id', 'tahun_anggaran'], 'uq_jadwal_id_tahun');
            $table->index(['tahun_anggaran', 'status']);
        });

        Schema::create('jadwal_unit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_jadwal')->constrained('jadwal')->cascadeOnDelete();
            $table->foreignId('id_unit')->constrained('unit');
            $table->dateTime('waktu_selesai_override');
            $table->text('alasan')->nullable();
            $table->timestamps();

            $table->unique(['id_jadwal', 'id_unit']);
        });

        Schema::create('dokumen_penetapan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_jadwal')->constrained('jadwal');
            $table->enum('jenis', ['perda_apbd', 'perkada_penjabaran', 'perda_perubahan', 'perkada_perubahan']);
            $table->string('nomor', 100);
            $table->date('tanggal');
            $table->string('file_path')->nullable();
            $this->audit($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dokumen_penetapan');
        Schema::dropIfExists('jadwal_unit');
        Schema::dropIfExists('jadwal');
        Schema::dropIfExists('periode_rpjmd');
        Schema::dropIfExists('sub_tahap');
        Schema::dropIfExists('tahap');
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
