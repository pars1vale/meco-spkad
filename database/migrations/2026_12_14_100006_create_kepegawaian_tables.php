<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kepegawaian & pejabat pengelola keuangan.
 * jabatan.kode (seed): PA, KPA, PPK_SKPD, PPTK, BP_PENGELUARAN, BP_PENERIMAAN, PPKD, BUD, KUASA_BUD.
 * PPK dan PPK-SKPD digabung menjadi satu jabatan PPK_SKPD (keputusan 14-12-2026).
 * Jabatan = peran dalam dokumen keuangan; hak akses aplikasi tetap lewat Spatie roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pangkat_golongan', function (Blueprint $table) {
            $table->id();
            $table->string('kode_panggol', 10)->unique();
            $table->string('nama_pangkat', 100);
            $table->string('nama_golongan', 20);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pegawai_profil', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_pangkat_golongan')->nullable()->constrained('pangkat_golongan');
            $table->string('nip', 30)->nullable()->unique();
            $table->string('nama');
            $table->text('nik')->nullable();  // cast 'encrypted' di model
            $table->text('npwp')->nullable(); // cast 'encrypted' di model
            $table->text('alamat')->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->timestamps();
        });

        Schema::create('jabatan', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama_jabatan');
            $table->timestamps();
        });

        Schema::create('pegawai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_pegawai_profil')->constrained('pegawai_profil');
            $table->foreignId('id_unit')->constrained('unit');
            $table->foreignId('id_jabatan')->nullable()->constrained('jabatan');
            $table->foreignId('id_atasan')->nullable()->constrained('pegawai');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->string('status', 30)->default('aktif');
            $table->timestamps();

            $table->index(['tahun_anggaran', 'id_unit']);
        });

        Schema::create('unit_pejabat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_unit')->constrained('unit');
            $table->foreignId('id_pegawai')->constrained('pegawai');
            $table->foreignId('id_jabatan')->constrained('jabatan');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->date('berlaku_mulai');
            $table->date('berlaku_selesai')->nullable();
            $table->string('status', 30)->default('aktif');
            $table->timestamps();

            $table->index(['id_unit', 'id_jabatan', 'tahun_anggaran']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('id_pegawai_profil')->references('id')->on('pegawai_profil')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['id_pegawai_profil']);
        });
        Schema::dropIfExists('unit_pejabat');
        Schema::dropIfExists('pegawai');
        Schema::dropIfExists('jabatan');
        Schema::dropIfExists('pegawai_profil');
        Schema::dropIfExists('pangkat_golongan');
    }
};
