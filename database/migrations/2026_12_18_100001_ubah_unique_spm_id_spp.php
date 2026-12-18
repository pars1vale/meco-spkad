<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Langkah 12c: "1 SPP = 1 SPM" berlaku untuk SPM yang belum dibatalkan saja. SPM yang dibatalkan (mis. setelah
 * ditolak BUD) tetap tersimpan sebagai jejak, dan SPP-nya boleh dibuatkan SPM baru. Aturan ini dijaga SpmService
 * (baris SPP dikunci saat SPM dibuat), jadi UNIQUE pada spm.id_spp diganti indeks biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spm', function (Blueprint $table) {
            // indeks pengganti dibuat lebih dulu: MySQL tidak mengizinkan indeks FK dihapus tanpa pengganti
            $table->index('id_spp', 'idx_spm_id_spp');
            $table->dropUnique('spm_id_spp_unique');
        });
    }

    public function down(): void
    {
        Schema::table('spm', function (Blueprint $table) {
            $table->unique('id_spp');
            $table->dropIndex('idx_spm_id_spp');
        });
    }
};
