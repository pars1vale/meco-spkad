<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pihak ketiga: bentuk (perorangan / badan usaha) & kategori (PNS / non-PNS).
 *  - badan usaha: nama_badan (perusahaan/jasa/usaha/lainnya), nama_pic & telepon wajib; kategori selalu non-PNS;
 *    kolom nama = nama_badan (nama tampilan di kontrak/SPP/SP2D);
 *  - perorangan: nama_badan & nama_pic kosong;
 *  - telepon & NIK (terenkripsi; NIK orang perorangan / PIC) opsional kecuali telepon badan usaha.
 * Data lama menjadi perorangan non-PNS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pihak_ketiga', function (Blueprint $table) {
            $table->enum('bentuk', ['perorangan', 'badan_usaha'])->default('perorangan')->after('jenis');
            $table->enum('kategori', ['pns', 'non_pns'])->default('non_pns')->after('bentuk');
            $table->string('nama_badan')->nullable()->after('nama');
            $table->string('nama_pic')->nullable()->after('nama_badan');
            $table->string('telepon', 30)->nullable()->after('nama_pic');
            $table->text('nik')->nullable()->after('telepon'); // cast 'encrypted' di model
        });

        DB::statement("ALTER TABLE pihak_ketiga ADD CONSTRAINT ck_pihak_ketiga_bentuk CHECK (
            (bentuk = 'perorangan' AND nama_badan IS NULL AND nama_pic IS NULL)
            OR (bentuk = 'badan_usaha' AND kategori = 'non_pns' AND nama_badan IS NOT NULL AND nama_pic IS NOT NULL AND telepon IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pihak_ketiga DROP CONSTRAINT ck_pihak_ketiga_bentuk');
        Schema::table('pihak_ketiga', fn (Blueprint $table) => $table->dropColumn(['bentuk', 'kategori', 'nama_badan', 'nama_pic', 'telepon', 'nik']));
    }
};
