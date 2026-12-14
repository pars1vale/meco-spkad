<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lintas modul: riwayat persetujuan, penandatangan dokumen (polimorfik, tanpa FK ke dokumen),
 * dan penomoran dokumen berurutan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_log', function (Blueprint $table) {
            $table->id();
            $table->enum('dokumen_type', [
                'sub_keg_bl', 'rka_pendapatan', 'rka_pembiayaan', 'dpa', 'spd', 'spp', 'spm', 'sp2d', 'spj',
            ]);
            $table->unsignedBigInteger('dokumen_id');
            $table->string('langkah', 50);
            $table->string('status_dari', 30)->nullable();
            $table->string('status_ke', 30);
            $table->foreignId('id_pegawai')->constrained('pegawai');
            $table->dateTime('waktu');
            $table->text('catatan')->nullable();

            $table->index(['dokumen_type', 'dokumen_id']);
        });

        Schema::create('dokumen_penandatangan', function (Blueprint $table) {
            $table->id();
            $table->enum('dokumen_type', ['spd', 'spp', 'spm', 'sp2d', 'spj']);
            $table->unsignedBigInteger('dokumen_id');
            $table->enum('peran', ['bendahara', 'pptk', 'kpa_pa', 'ppk_skpd', 'kuasa_bud', 'bud']);
            $table->foreignId('id_pegawai')->nullable()->constrained('pegawai');
            $table->string('nama'); // snapshot
            $table->string('nip', 30)->nullable();
            $table->string('jabatan');
            $table->date('tanggal')->nullable();
            $table->timestamps();

            $table->unique(['dokumen_type', 'dokumen_id', 'peran'], 'uq_dok_ttd_peran');
        });

        /*
         * Nomor resmi diberikan di dalam DB::transaction + lockForUpdate pada baris counter ini:
         * urut tanpa celah, tidak dipakai ulang.
         * Catatan: id_unit / periode_berjalan boleh NULL, dan MySQL/MariaDB tidak menganggap NULL
         * bentrok pada UNIQUE. Service penomoran wajib mencari baris dengan whereNull() yang tepat
         * sebelum membuat baris baru (firstOrCreate dalam transaksi yang sama).
         */
        Schema::create('penomoran', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->enum('jenis_dokumen', ['spd', 'spp', 'spm', 'sp2d', 'spj']);
            $table->enum('cakupan', ['global', 'unit']);
            $table->foreignId('id_unit')->nullable()->constrained('unit'); // null bila global
            $table->string('format_nomor', 150); // contoh: {URUT}/SPD/{TAHUN}
            $table->unsignedTinyInteger('panjang_urut')->default(4);
            $table->enum('reset_periode', ['tahunan', 'bulanan'])->default('tahunan');
            $table->char('periode_berjalan', 6)->nullable(); // YYYYMM; null bila tahunan
            $table->enum('diberikan_saat', ['simpan', 'ajukan', 'otorisasi', 'terbit'])->default('otorisasi');
            $table->unsignedInteger('nomor_terakhir')->default(0);
            $table->timestamps();

            $table->unique(
                ['tahun_anggaran', 'jenis_dokumen', 'cakupan', 'id_unit', 'periode_berjalan'],
                'uq_penomoran_counter'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penomoran');
        Schema::dropIfExists('dokumen_penandatangan');
        Schema::dropIfExists('approval_log');
    }
};
