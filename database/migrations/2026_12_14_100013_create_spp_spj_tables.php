<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SPJ (UP/GU, TU) dan SPP (UP, GU, TU, LS) beserta rincian & potongan pajak.
 * Penatausahaan hanya MEMBACA tabel penganggaran (dpa_rincian, rka_rincian, akun, spd).
 *
 * Aturan di service:
 *  - SPP hanya untuk DPA aktif (jadwal.is_dpa_aktif), DPA disahkan/dikunci, dan SPD tersedia
 *  - SUM(spp_rincian.nilai) = spp.nilai_spp (kecuali UP)
 *  - SUM SPP aktif per id_rincian_akar <= sisa pagu dpa_rincian
 *  - SUM(spj_rincian.nilai) = spj.total_spj
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spj', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');
            $table->enum('jenis', ['UP_GU', 'TU']);
            $table->string('nomor_spj', 100)->nullable();
            $table->unsignedInteger('nomor_urut')->nullable();
            $table->date('periode_awal');
            $table->date('periode_akhir');
            $table->decimal('total_spj', 18, 2)->default(0);
            $table->enum('status', ['draft', 'diajukan', 'disahkan_ppk', 'ditolak'])->default('draft');
            $table->date('tanggal_pengesahan')->nullable();
            $this->audit($table);

            $table->unique(['id_unit', 'tahun_anggaran', 'nomor_spj']);
        });

        Schema::create('spp', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit'); // unit pengaju
            $table->enum('jenis', ['UP', 'GU', 'TU', 'LS_GAJI', 'LS_BARJAS', 'LS_LAINNYA']);
            $table->string('nomor_spp', 100)->nullable();
            $table->unsignedInteger('nomor_urut')->nullable();
            $table->date('tanggal_spp');
            $table->text('uraian');
            $table->decimal('nilai_spp', 18, 2)->default(0); // bruto
            $table->foreignId('id_spd')->nullable()->constrained('spd');
            $table->foreignId('id_spj')->nullable()->constrained('spj');                    // GU/TU
            $table->foreignId('id_pihak_ketiga')->nullable()->constrained('pihak_ketiga'); // wajib LS
            $table->foreignId('id_kontrak')->nullable()->constrained('kontrak');           // LS barang/jasa
            $table->foreignId('id_rekening_skpd')->nullable()->constrained('rekening_skpd'); // wajib UP/GU/TU
            $table->enum('status', ['draft', 'diajukan', 'diverifikasi_ppk', 'ditolak', 'disetujui', 'dibatalkan'])->default('draft');
            $table->text('alasan_tolak')->nullable();
            $this->audit($table);

            $table->unique(['id_unit', 'tahun_anggaran', 'jenis', 'nomor_spp'], 'uq_spp_nomor');
        });
        DB::statement("ALTER TABLE spp ADD CONSTRAINT ck_spp_ls_pihak_ketiga CHECK (jenis NOT IN ('LS_GAJI','LS_BARJAS','LS_LAINNYA') OR id_pihak_ketiga IS NOT NULL)");
        DB::statement("ALTER TABLE spp ADD CONSTRAINT ck_spp_up_gu_tu_rekening CHECK (jenis NOT IN ('UP','GU','TU') OR id_rekening_skpd IS NOT NULL)");

        Schema::create('spp_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_spp')->constrained('spp')->cascadeOnDelete();
            $table->foreignId('id_dpa_rincian')->nullable()->constrained('dpa_rincian'); // UP tidak dirinci
            $table->foreignId('id_akun')->constrained('akun');
            $table->foreignId('id_rincian_akar')->nullable()->constrained('rka_rincian'); // snapshot immutable
            $table->text('uraian')->nullable();
            $table->decimal('nilai', 18, 2)->default(0);
            $table->timestamps();

            $table->index('id_rincian_akar');
        });

        Schema::create('spp_potongan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_spp')->constrained('spp')->cascadeOnDelete();
            $table->enum('jenis_pajak', ['PPN', 'PPh21', 'PPh22', 'PPh23', 'PPh4_2', 'lainnya']);
            $table->foreignId('id_akun_potongan')->constrained('akun');
            $table->text('uraian')->nullable();
            $table->decimal('nilai', 18, 2)->default(0);
            $table->string('kode_billing', 30)->nullable();
            $table->string('ntpn', 30)->nullable(); // diisi setelah setor
            $table->date('tanggal_setor')->nullable();
            $table->timestamps();
        });

        Schema::create('spj_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_spj')->constrained('spj')->cascadeOnDelete();
            $table->foreignId('id_dpa_rincian')->constrained('dpa_rincian');
            $table->foreignId('id_akun')->constrained('akun');
            $table->foreignId('id_rincian_akar')->constrained('rka_rincian'); // snapshot immutable
            $table->foreignId('id_pihak_ketiga')->nullable()->constrained('pihak_ketiga');
            $table->foreignId('id_spp_pengganti')->nullable()->constrained('spp'); // diisi saat diganti SPP-GU
            $table->date('tanggal_bukti');
            $table->string('nomor_bukti', 100);
            $table->text('uraian');
            $table->decimal('nilai', 18, 2)->default(0);
            $table->timestamps();

            $table->index('id_rincian_akar');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spj_rincian');
        Schema::dropIfExists('spp_potongan');
        Schema::dropIfExists('spp_rincian');
        Schema::dropIfExists('spp');
        Schema::dropIfExists('spj');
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
