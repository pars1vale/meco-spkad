<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wilayah hierarkis (menggantikan data_daerah, data_kecamatan, data_kelurahan) dan label prioritas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_induk')->nullable()->constrained('wilayah');
            $table->enum('jenis', ['daerah', 'distrik', 'kecamatan', 'kampung', 'kelurahan', 'desa']);
            $table->string('kode_wilayah', 30)->index();
            $table->string('nama_wilayah');
            $table->timestamps();
        });

        Schema::create('label_prioritas', function (Blueprint $table) {
            $table->id();
            $table->enum('level', ['pusat', 'provinsi', 'kabkota']);
            $table->foreignId('id_wilayah')->nullable()->constrained('wilayah');
            $table->text('nama_label');
            $table->unsignedSmallInteger('tahun_awal');
            $table->unsignedSmallInteger('tahun_akhir')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_prioritas');
        Schema::dropIfExists('wilayah');
    }
};
