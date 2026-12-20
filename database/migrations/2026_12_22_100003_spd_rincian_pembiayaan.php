<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12h4: SPD SKPKD memuat pengeluaran pembiayaan. Baris level 'pembiayaan' = rekening 6.2 DPA pembiayaan
 * (id_akun wajib, tanpa sub kegiatan), terlepas dari level penerbitan kebijakan SPD untuk belanja.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE spd_rincian MODIFY level ENUM('unit','program','kegiatan','sub_kegiatan','rekening','pembiayaan') NOT NULL");
        DB::statement("ALTER TABLE spd_rincian ADD CONSTRAINT ck_spd_rincian_pembiayaan CHECK (level <> 'pembiayaan' OR (id_akun IS NOT NULL AND id_sub_keg_bl IS NULL))");
    }

    public function down(): void
    {
        DB::table('spd_rincian')->where('level', 'pembiayaan')->delete();
        DB::statement('ALTER TABLE spd_rincian DROP CONSTRAINT ck_spd_rincian_pembiayaan');
        DB::statement("ALTER TABLE spd_rincian MODIFY level ENUM('unit','program','kegiatan','sub_kegiatan','rekening') NOT NULL");
    }
};
