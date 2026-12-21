<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bypass kontrol intern super-admin (config spkad.admin_bypass_kontrol, hanya non-production):
 *  - approval_log.id_pegawai boleh kosong (pelaku super-admin tanpa data pegawai)
 *  - approval_log.id_user: akun pelaku (diisi untuk semua aksi baru)
 *  - approval_log.kontrol_dilewati: daftar kontrol yang dilewati, mis. "pegawai,pisah_tugas,pejabat"
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE approval_log MODIFY id_pegawai BIGINT UNSIGNED NULL');
        Schema::table('approval_log', function (Blueprint $table) {
            $table->foreignId('id_user')->nullable()->after('id_pegawai')->constrained('users')->nullOnDelete();
            $table->string('kontrol_dilewati', 100)->nullable()->after('catatan');
        });
    }

    public function down(): void
    {
        if (DB::table('approval_log')->whereNull('id_pegawai')->exists()) {
            throw new RuntimeException('Ada approval_log tanpa pegawai (aksi bypass admin); rollback dibatalkan agar jejak audit tidak hilang.');
        }
        Schema::table('approval_log', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_user');
            $table->dropColumn('kontrol_dilewati');
        });
        DB::statement('ALTER TABLE approval_log MODIFY id_pegawai BIGINT UNSIGNED NOT NULL');
    }
};
