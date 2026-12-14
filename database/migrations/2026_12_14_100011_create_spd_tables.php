<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kebijakan & Surat Penyediaan Dana (SPD).
 * Periode & level penerbitan mengikuti kebijakan_spd tahun berjalan (periode_spd, penerbitan_spd).
 * Aturan di service:
 *  - SUM SPD kumulatif <= SUM RAK kumulatif (per unit, sub_kegiatan, akun), lintas versi jadwal
 *  - id_jadwal = jadwal dengan is_dpa_aktif saat SPD dibuat
 *  - satu SPD aktif (status != dibatalkan) per (unit, tahun, jenis_periode, urutan_periode)
 *    bila penerbitan per-SKPD; tidak bisa jadi UNIQUE DB karena bergantung status
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periode_spd', function (Blueprint $table) {
            $table->id();
            $table->string('nama_periode_spd', 50); // bulan / triwulan / semester
            $table->timestamps();
        });

        Schema::create('penerbitan_spd', function (Blueprint $table) {
            $table->id();
            $table->string('nama_penerbitan_spd', 50); // per-skpd / program / kegiatan / sub-kegiatan / rekening
            $table->timestamps();
        });

        Schema::create('kebijakan_spd', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran')->unique();
            $table->foreignId('id_periode_spd')->constrained('periode_spd');
            $table->foreignId('id_penerbitan_spd')->constrained('penerbitan_spd');
            $table->timestamps();
        });

        Schema::create('spd', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_jadwal'); // jadwal berjalan saat SPD dibuat
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_kebijakan_spd')->constrained('kebijakan_spd');
            $table->foreignId('id_unit')->constrained('unit');
            // Tanpa id_dpa (menyimpang dari ERD, keputusan 14-12-2026): satu SPD dapat mencakup banyak DPA
            // (mis. penerbitan per-SKPD, periode bulanan = 12 SPD/SKPD/tahun per jadwal).
            // Hubungan ke DPA lewat spd_rincian (id_sub_keg_bl / id_akun) + id_jadwal.
            $table->unsignedInteger('nomor_urut')->nullable();   // null sampai otorisasi
            $table->string('nomor_spd', 100)->nullable();        // format dari tabel penomoran
            $table->date('tanggal_dibuat');
            $table->unsignedTinyInteger('bulan_terbit');
            $table->enum('jenis_periode', ['bulan', 'triwulan', 'semester']);
            $table->unsignedTinyInteger('urutan_periode');
            $table->unsignedTinyInteger('periode_bulan_awal');
            $table->unsignedTinyInteger('periode_bulan_akhir');
            $table->enum('status', ['draft', 'diajukan', 'diotorisasi_bud', 'dikunci', 'dibatalkan'])->default('draft');
            $table->date('tanggal_otorisasi')->nullable();
            $table->foreignId('id_pegawai_otorisasi')->nullable()->constrained('pegawai');
            $table->string('ttd_nama')->nullable();
            $table->string('ttd_nip', 30)->nullable();
            $table->string('ttd_jabatan')->nullable();
            $this->audit($table);

            $table->foreign(['id_jadwal', 'tahun_anggaran'], 'fk_spd_jadwal')
                ->references(['id', 'tahun_anggaran'])->on('jadwal');
            // berlaku bila cakupan penomoran SPD = global (NULL nomor_urut tidak bentrok)
            $table->unique(['tahun_anggaran', 'nomor_urut'], 'uq_spd_tahun_nomor_urut');
        });
        DB::statement('ALTER TABLE spd ADD CONSTRAINT ck_spd_bulan_terbit CHECK (bulan_terbit BETWEEN 1 AND 12)');
        DB::statement('ALTER TABLE spd ADD CONSTRAINT ck_spd_periode CHECK ('
            .'periode_bulan_awal BETWEEN 1 AND 12 AND periode_bulan_akhir BETWEEN 1 AND 12 '
            .'AND periode_bulan_awal <= periode_bulan_akhir)');

        Schema::create('spd_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_spd')->constrained('spd')->cascadeOnDelete();
            $table->enum('level', ['unit', 'program', 'kegiatan', 'sub_kegiatan', 'rekening']);
            $table->foreignId('id_program')->nullable()->constrained('program');
            $table->foreignId('id_kegiatan')->nullable()->constrained('kegiatan');
            $table->foreignId('id_sub_keg_bl')->nullable()->constrained('sub_keg_bl');
            $table->foreignId('id_akun')->nullable()->constrained('akun'); // terisi bila level = rekening
            $table->decimal('nilai', 18, 2)->default(0);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE spd_rincian ADD CONSTRAINT ck_spd_rincian_rekening CHECK (level <> 'rekening' OR id_akun IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('spd_rincian');
        Schema::dropIfExists('spd');
        Schema::dropIfExists('kebijakan_spd');
        Schema::dropIfExists('penerbitan_spd');
        Schema::dropIfExists('periode_spd');
    }

    private function audit(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamps();
        $table->softDeletes();
    }
};
