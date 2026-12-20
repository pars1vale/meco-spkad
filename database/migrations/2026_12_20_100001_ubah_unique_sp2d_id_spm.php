<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Langkah 12d: "1 SPM = 1 SP2D" berlaku untuk SP2D yang belum dibatalkan saja. SP2D yang dibatalkan tetap tersimpan
 * sebagai jejak (nomornya tidak dipakai ulang), dan SPM-nya kembali ke antrian siap SP2D: diterbitkan ulang, atau
 * ditolak BUD agar SPM & SPP dapat dibatalkan. Aturan ini dijaga Sp2dService (baris SPM dikunci saat SP2D dibuat),
 * jadi UNIQUE pada sp2d.id_spm diganti indeks biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sp2d', function (Blueprint $table) {
            // indeks pengganti dibuat lebih dulu: MySQL tidak mengizinkan indeks FK dihapus tanpa pengganti
            $table->index('id_spm', 'idx_sp2d_id_spm');
            $table->dropUnique('sp2d_id_spm_unique');
        });
    }

    public function down(): void
    {
        Schema::table('sp2d', function (Blueprint $table) {
            $table->unique('id_spm');
            $table->dropIndex('idx_sp2d_id_spm');
        });
    }
};
