<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RKA belanja (menggantikan data_rka) + RAK, RKA pendapatan & pembiayaan
 * (menggantikan data_pendapatan, data_pembiayaan).
 *
 * Aturan di service (bukan CHECK DB):
 *  - id_akun harus akun daun dengan jenis_akun = belanja
 *  - pasangan (id_standar_harga, id_akun) harus ada di standar_harga_rek_belanja
 *  - total_harga = round(volume_total x harga_satuan x (1 + ppn_persen/100), 2)
 *  - SUM(rak_rincian.nilai) per rincian = rka_rincian.total_harga
 *  - id_rincian_akar = id sendiri untuk baris pertama; versi berikutnya menyalin akar dari asal
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rka_kelompok', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_sub_keg_bl')->constrained('sub_keg_bl')->cascadeOnDelete();
            // Menyimpang dari ERD (keputusan 14-12-2026): 2 tingkat seperti SIPD,
            // subtitle [#] (id_induk NULL) > paket/keterangan [-] (id_induk = subtitle). Rincian menunjuk kelompok terdalam.
            $table->foreignId('id_induk')->nullable()->constrained('rka_kelompok')->cascadeOnDelete();
            $table->enum('tipe', ['paket', 'subtitle']);
            $table->unsignedInteger('urutan')->default(0);
            $table->text('uraian');
            $this->audit($table);
        });

        Schema::create('rka_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_kelompok')->constrained('rka_kelompok')->cascadeOnDelete();
            $table->foreignId('id_akun')->constrained('akun');
            $table->foreignId('id_standar_harga')->nullable()->constrained('standar_harga');
            $table->foreignId('id_sumberdana_subkeg')->constrained('sub_keg_bl_sumberdana');
            $table->foreignId('id_satuan')->constrained('satuan');
            $table->foreignId('id_rincian_asal')->nullable()->constrained('rka_rincian');
            // nullable hanya karena id baru diketahui setelah insert; service wajib mengisinya
            $table->foreignId('id_rincian_akar')->nullable()->constrained('rka_rincian');
            $table->text('nama_komponen');
            $table->text('spesifikasi_komponen')->nullable();
            $table->decimal('volume_total', 18, 4);
            $table->decimal('harga_satuan', 18, 2); // snapshot SSH
            $table->decimal('ppn_persen', 5, 2)->default(0);
            $table->decimal('total_harga', 18, 2);
            $table->unsignedInteger('urutan')->default(0);
            $table->boolean('is_aktif')->default(true);
            $this->audit($table);
        });

        Schema::create('rka_koefisien', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_rincian')->constrained('rka_rincian')->cascadeOnDelete();
            $table->unsignedTinyInteger('urutan');
            $table->decimal('volume', 18, 4);
            $table->foreignId('id_satuan')->constrained('satuan');
            $table->timestamps();

            $table->unique(['id_rincian', 'urutan']);
        });
        DB::statement('ALTER TABLE rka_koefisien ADD CONSTRAINT ck_rka_koefisien_urutan CHECK (urutan BETWEEN 1 AND 4)');

        Schema::create('rak_rincian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_rincian')->constrained('rka_rincian')->cascadeOnDelete();
            $table->unsignedTinyInteger('bulan');
            $table->decimal('nilai', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['id_rincian', 'bulan']);
        });
        DB::statement('ALTER TABLE rak_rincian ADD CONSTRAINT ck_rak_rincian_bulan CHECK (bulan BETWEEN 1 AND 12)');

        foreach (['rka_pendapatan', 'rka_pembiayaan'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_jadwal')->constrained('jadwal');
                $table->foreignId('id_unit')->constrained('unit');
                $table->foreignId('id_akun')->constrained('akun');
                $table->foreignId('id_sumber_dana')->nullable()->constrained('sumber_dana');
                $table->text('uraian');
                $table->text('keterangan')->nullable();
                $table->decimal('nilai', 18, 2)->default(0);
                $table->string('status', 30)->default('draft');
                $this->audit($table);

                $table->index(['id_jadwal', 'id_unit']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rka_pembiayaan');
        Schema::dropIfExists('rka_pendapatan');
        Schema::dropIfExists('rak_rincian');
        Schema::dropIfExists('rka_koefisien');
        Schema::dropIfExists('rka_rincian');
        Schema::dropIfExists('rka_kelompok');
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
