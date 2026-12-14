<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perangkat daerah (menggantikan data_unit). SKPD = unit tanpa induk; sub unit menunjuk id_induk.
 * Pagu unit tidak disimpan: dihitung dari SUM(sub_keg_bl.pagu_rincian).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_induk')->nullable()->constrained('unit');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->string('kode_unit', 50);
            $table->text('nama_unit');
            $table->string('posisi', 30)->nullable();
            $table->string('status', 30)->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('is_skpd')->storedAs('id_induk IS NULL');
            $table->timestamps();

            $table->unique(['kode_unit', 'tahun_anggaran']);
        });

        Schema::create('unit_bidang_urusan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_unit')->constrained('unit')->cascadeOnDelete();
            $table->foreignId('id_bidang_urusan')->constrained('bidang_urusan');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->unsignedTinyInteger('level'); // urutan bidang urusan 1..3
            $table->timestamps();

            $table->unique(['id_unit', 'id_bidang_urusan', 'tahun_anggaran'], 'uq_unit_bidur_tahun');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_bidang_urusan');
        Schema::dropIfExists('unit');
    }
};
