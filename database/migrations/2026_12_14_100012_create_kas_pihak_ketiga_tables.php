<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referensi penatausahaan: bank, RKUD, rekening SKPD, besaran UP, pihak ketiga, kontrak.
 * Saldo rekening tidak disimpan; dihitung dari buku kas (fase berikutnya).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank', function (Blueprint $table) {
            $table->id();
            $table->string('kode_bank', 20)->unique();
            $table->string('nama_bank');
            $table->timestamps();
        });

        Schema::create('jenis_rkud', function (Blueprint $table) {
            $table->id();
            $table->string('kode_jenis_rkud', 20)->unique();
            $table->string('nama_jenis_rkud');
            $table->timestamps();
        });

        Schema::create('rkud', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_jenis_rkud')->constrained('jenis_rkud');
            $table->foreignId('id_bank')->constrained('bank');
            $table->string('nama_rekening');
            $table->string('nomor_rekening', 50)->unique();
            $table->timestamps();
        });

        Schema::create('rekening_skpd', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');
            $table->foreignId('id_bank')->constrained('bank');
            $table->string('no_rekening', 50);
            $table->string('nama_rekening');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tahun_anggaran', 'id_unit']);
        });

        Schema::create('besaran_up', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');
            $table->decimal('besaran_up', 18, 2)->default(0);
            $table->decimal('besaran_up_kkpd', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['tahun_anggaran', 'id_unit']);
        });

        Schema::create('pihak_ketiga', function (Blueprint $table) {
            $table->id();
            $table->enum('jenis', ['rekanan', 'pegawai', 'bendahara', 'lainnya']);
            $table->string('nama');
            $table->text('npwp')->nullable(); // cast 'encrypted' di model
            $table->text('alamat')->nullable();
            $table->foreignId('id_bank')->nullable()->constrained('bank');
            $table->string('no_rekening', 50)->nullable();
            $table->string('nama_rekening')->nullable();
            $table->boolean('active')->default(true);
            $this->audit($table);
        });

        Schema::create('kontrak', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');
            $table->foreignId('id_sub_kegiatan')->constrained('sub_kegiatan'); // kunci bisnis stabil lintas versi jadwal
            $table->foreignId('id_pihak_ketiga')->constrained('pihak_ketiga');
            $table->string('nomor_kontrak', 100);
            $table->date('tanggal_kontrak');
            $table->decimal('nilai_kontrak', 18, 2);
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_selesai')->nullable();
            $table->enum('status', ['aktif', 'selesai', 'putus'])->default('aktif');
            $this->audit($table);

            $table->unique(['id_unit', 'tahun_anggaran', 'nomor_kontrak']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kontrak');
        Schema::dropIfExists('pihak_ketiga');
        Schema::dropIfExists('besaran_up');
        Schema::dropIfExists('rekening_skpd');
        Schema::dropIfExists('rkud');
        Schema::dropIfExists('jenis_rkud');
        Schema::dropIfExists('bank');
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
