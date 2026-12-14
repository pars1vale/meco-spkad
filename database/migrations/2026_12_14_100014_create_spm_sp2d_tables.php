<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SPM (1:1 dengan SPP) dan SP2D (1:1 dengan SPM).
 * Aturan di service: spm.nilai_spm = spp.nilai_spp; sp2d.nilai_brutto = spm.nilai_spm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spm', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_unit')->constrained('unit');
            $table->foreignId('id_spp')->unique()->constrained('spp');
            $table->enum('jenis', ['UP', 'GU', 'TU', 'LS_GAJI', 'LS_BARJAS', 'LS_LAINNYA']); // salin dari SPP
            $table->string('nomor_spm', 100)->nullable();
            $table->unsignedInteger('nomor_urut')->nullable();
            $table->date('tanggal_spm');
            $table->decimal('nilai_spm', 18, 2)->default(0);
            $table->decimal('nilai_potongan', 18, 2)->default(0);
            $table->decimal('nilai_bersih', 18, 2)->default(0);
            $table->enum('status', ['draft', 'diajukan_ke_bud', 'diterima_bud', 'ditolak', 'dibatalkan'])->default('draft');
            $table->text('alasan_tolak')->nullable();
            $this->audit($table);

            $table->unique(['id_unit', 'tahun_anggaran', 'jenis', 'nomor_spm'], 'uq_spm_nomor');
        });
        DB::statement('ALTER TABLE spm ADD CONSTRAINT ck_spm_nilai_bersih CHECK (nilai_bersih = nilai_spm - nilai_potongan)');

        Schema::create('sp2d', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->foreignId('id_spm')->unique()->constrained('spm');
            $table->foreignId('id_unit_bud')->constrained('unit'); // unit PPKD/BKAD
            $table->foreignId('id_rkud')->constrained('rkud');      // sumber kas
            $table->foreignId('id_pihak_ketiga')->nullable()->constrained('pihak_ketiga');   // LS
            $table->foreignId('id_rekening_skpd')->nullable()->constrained('rekening_skpd'); // UP/GU/TU
            $table->string('nomor_sp2d', 100)->nullable();
            $table->unsignedInteger('nomor_urut')->nullable();
            $table->date('tanggal_sp2d');
            $table->date('tanggal_cair')->nullable();
            $table->decimal('nilai_brutto', 18, 2)->default(0);
            $table->decimal('nilai_potongan', 18, 2)->default(0);
            $table->decimal('nilai_netto', 18, 2)->default(0);
            $table->string('no_ref_bank', 100)->nullable();
            $table->enum('status', ['diterbitkan', 'dicairkan', 'dibatalkan'])->default('diterbitkan');
            $table->text('alasan_batal')->nullable();
            $this->audit($table);

            $table->unique(['tahun_anggaran', 'nomor_sp2d']);
        });
        DB::statement('ALTER TABLE sp2d ADD CONSTRAINT ck_sp2d_nilai_netto CHECK (nilai_netto = nilai_brutto - nilai_potongan)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sp2d');
        Schema::dropIfExists('spm');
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
