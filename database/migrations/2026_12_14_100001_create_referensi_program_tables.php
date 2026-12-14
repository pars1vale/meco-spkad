<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master nomenklatur: urusan > bidang_urusan > program > kegiatan > sub_kegiatan.
 * berlaku_dari / berlaku_sampai (tahun) menggantikan duplikasi per tahun; berlaku_sampai NULL = masih berlaku.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('urusan', function (Blueprint $table) {
            $table->id();
            $table->string('kode_urusan', 50)->index();
            $table->string('nama_urusan');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('berlaku_dari');
            $table->unsignedSmallInteger('berlaku_sampai')->nullable();
            $table->timestamps();
        });

        Schema::create('bidang_urusan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_urusan')->constrained('urusan');
            $table->string('kode_bidang_urusan', 50)->index();
            $table->string('nama_bidang_urusan');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('berlaku_dari');
            $table->unsignedSmallInteger('berlaku_sampai')->nullable();
            $table->timestamps();
        });

        Schema::create('program', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_bidang_urusan')->constrained('bidang_urusan');
            $table->string('kode_program', 50)->index();
            $table->text('nama_program');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('berlaku_dari');
            $table->unsignedSmallInteger('berlaku_sampai')->nullable();
            $table->timestamps();
        });

        Schema::create('kegiatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_program')->constrained('program');
            $table->string('kode_kegiatan', 50)->index();
            $table->text('nama_kegiatan');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('berlaku_dari');
            $table->unsignedSmallInteger('berlaku_sampai')->nullable();
            $table->timestamps();
        });

        Schema::create('sub_kegiatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_kegiatan')->constrained('kegiatan');
            $table->string('kode_sub_kegiatan', 50);
            $table->string('kode_lengkap', 100)->index();
            $table->text('nama_sub_kegiatan');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('berlaku_dari');
            $table->unsignedSmallInteger('berlaku_sampai')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_kegiatan');
        Schema::dropIfExists('kegiatan');
        Schema::dropIfExists('program');
        Schema::dropIfExists('bidang_urusan');
        Schema::dropIfExists('urusan');
    }
};
