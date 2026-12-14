<?php

namespace App\Console\Commands;

use App\Services\Etl\LegacyImportService;
use Illuminate\Console\Command;

/**
 * Impor data database lama (koneksi 'legacy') ke skema baru. Sekali jalan, pada database baru yang sudah di-seed.
 *
 *   php artisan etl:legacy --dry-run     # uji: semua dijalankan lalu di-rollback
 *   php artisan etl:legacy               # simpan
 */
class EtlLegacyCommand extends Command
{
    protected $signature = 'etl:legacy
        {--tahun=2026 : Tahun anggaran yang diimpor}
        {--dry-run : Jalankan & verifikasi, lalu batalkan (rollback)}';

    protected $description = 'Impor data lama (SIPD) dari koneksi legacy ke skema ERD Terpadu v2';

    public function handle(LegacyImportService $service): int
    {
        $tahun = (int) $this->option('tahun');
        $dryRun = (bool) $this->option('dry-run');

        $this->info(sprintf('ETL legacy -> %s, tahun %d%s', config('database.connections.'.config('database.default').'.database'), $tahun, $dryRun ? ' [DRY RUN]' : ''));

        try {
            $hasil = $service->jalankan($tahun, $dryRun, fn (string $pesan) => $this->line($pesan));
        } catch (\Throwable $e) {
            $this->error('Gagal, tidak ada data yang tersimpan: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(['Pemeriksaan', 'Lama', 'Baru', 'Status'], $hasil['laporan']);

        if ($hasil['peringatan']) {
            $this->warn('Peringatan ('.count($hasil['peringatan']).'):');
            foreach ($hasil['peringatan'] as $p) {
                $this->line('  - '.$p);
            }
        }

        $gagal = collect($hasil['laporan'])->where(3, 'BEDA')->count();
        $this->newLine();
        $dryRun
            ? $this->info('DRY RUN selesai: semua perubahan dibatalkan.')
            : $this->info('ETL selesai dan tersimpan.');

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }
}
