<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master: satuan, akun (rekening), standar harga (SSH/HSPK/ASB/SBU) + mapping rekening belanja, sumber dana.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('satuan', function (Blueprint $table) {
            $table->id();
            $table->string('nama_satuan', 100)->unique();
            $table->timestamps();
        });

        Schema::create('kelompok_standar_harga', function (Blueprint $table) {
            $table->id();
            $table->string('kode_kel_standar_harga', 50)->unique();
            $table->text('nama_kel_standar_harga');
            $table->timestamps();
        });

        Schema::create('akun', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_induk')->nullable()->constrained('akun');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->string('kode_akun', 50);
            $table->text('nama_akun');
            $table->unsignedTinyInteger('level');
            // NULL untuk akun di luar LRA (mis. akun potongan/utang pajak yang dirujuk spp_potongan)
            $table->enum('jenis_akun', ['belanja', 'pendapatan', 'pembiayaan'])->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('is_bagi_hasil')->default(false);
            $table->boolean('is_bankeu_khusus')->default(false);
            $table->boolean('is_bankeu_umum')->default(false);
            $table->boolean('is_barjas')->default(false);
            $table->boolean('is_bos')->default(false);
            $table->boolean('is_btt')->default(false);
            $table->boolean('is_bunga')->default(false);
            $table->boolean('is_gaji_asn')->default(false);
            $table->boolean('is_hibah_barang')->default(false);
            $table->boolean('is_hibah_uang')->default(false);
            $table->boolean('is_modal_tanah')->default(false);
            $table->boolean('is_sosial_barang')->default(false);
            $table->boolean('is_sosial_uang')->default(false);
            $table->boolean('is_subsidi')->default(false);
            $table->timestamps();

            $table->unique(['kode_akun', 'tahun_anggaran']);
            $table->index(['tahun_anggaran', 'jenis_akun', 'level']);
        });

        Schema::create('standar_harga', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_satuan')->constrained('satuan');
            $table->foreignId('id_kel_standar_harga')->constrained('kelompok_standar_harga');
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->string('tipe_standar_harga', 20); // SSH, HSPK, ASB, SBU
            $table->string('kode_standar_harga', 50);
            $table->text('nama_standar_harga');
            $table->string('jenis_produk', 100)->nullable();
            $table->text('spesifikasi')->nullable();
            $table->decimal('harga', 18, 2);
            $table->decimal('tkdn', 5, 2)->nullable();
            $table->boolean('is_pdn')->default(false);
            $table->text('ket_teks')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['kode_standar_harga', 'tahun_anggaran']);
        });

        Schema::create('standar_harga_rek_belanja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_standar_harga')->constrained('standar_harga')->cascadeOnDelete();
            $table->foreignId('id_akun')->constrained('akun');
            $table->timestamps();

            $table->unique(['id_standar_harga', 'id_akun']);
        });

        Schema::create('sumber_dana', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->string('kode_dana', 50);
            $table->text('nama_dana');
            $table->string('sumber_dana', 100)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['kode_dana', 'tahun_anggaran']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sumber_dana');
        Schema::dropIfExists('standar_harga_rek_belanja');
        Schema::dropIfExists('standar_harga');
        Schema::dropIfExists('akun');
        Schema::dropIfExists('kelompok_standar_harga');
        Schema::dropIfExists('satuan');
    }
};
