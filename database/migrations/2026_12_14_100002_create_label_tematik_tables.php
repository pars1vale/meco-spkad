<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Label tematik sub kegiatan: Standar Pelayanan Minimal (SPM) dan Kemiskinan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spm_label', function (Blueprint $table) {
            $table->id();
            $table->string('abjad_spm', 10);
            $table->text('spm_teks');
            $table->string('kode_layanan', 50);
            $table->text('layanan_teks');
            $table->text('dashuk_teks')->nullable();
            $table->boolean('set_prov')->default(false);
            $table->boolean('is_kab_kota')->default(false);
            $table->unsignedSmallInteger('tahun_anggaran')->index();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('mapping_spm_subkegiatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_spm_label')->constrained('spm_label')->cascadeOnDelete();
            $table->foreignId('id_sub_kegiatan')->constrained('sub_kegiatan');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['id_spm_label', 'id_sub_kegiatan', 'tahun_anggaran'], 'uq_mapping_spm_subkeg');
        });

        Schema::create('kemiskinan_label', function (Blueprint $table) {
            $table->id();
            $table->text('kelompok_teks');
            $table->text('sifat_teks')->nullable();
            $table->text('strategi_teks')->nullable();
            $table->unsignedSmallInteger('tahun_anggaran')->index();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('mapping_kemiskinan_subkegiatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_kemiskinan_label')->constrained('kemiskinan_label')->cascadeOnDelete();
            $table->foreignId('id_sub_kegiatan')->constrained('sub_kegiatan');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['id_kemiskinan_label', 'id_sub_kegiatan', 'tahun_anggaran'], 'uq_mapping_kemiskinan_subkeg');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapping_kemiskinan_subkegiatan');
        Schema::dropIfExists('kemiskinan_label');
        Schema::dropIfExists('mapping_spm_subkegiatan');
        Schema::dropIfExists('spm_label');
    }
};
