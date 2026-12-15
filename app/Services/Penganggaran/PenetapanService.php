<?php

namespace App\Services\Penganggaran;

use App\Exceptions\AturanBisnisException;
use App\Models\Penganggaran\RkaPembiayaan;
use App\Models\Penganggaran\RkaPendapatan;
use App\Models\Penganggaran\SubKegBl;
use App\Models\Penjadwalan\DokumenPenetapan;
use App\Models\Penjadwalan\Jadwal;
use App\Services\Penjadwalan\JadwalService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 8f: penetapan anggaran satu jadwal (pemda-wide, tanpa cakupan unit).
 *
 *  1. Tetapkan: jadwal sudah DITUTUP (tidak ada input lagi), tidak ada masalah hasil periksa(), lalu semua
 *     dokumen divalidasi → ditetapkan. Dokumen selain divalidasi/ditetapkan/dikunci adalah masalah.
 *  2. Kunci: semua dokumen sudah ditetapkan dan jadwal memiliki dokumen penetapan (Perda/Perkada);
 *     dokumen → dikunci, lalu jadwal → dikunci (setelah itu dapat dijadikan DPA aktif di menu Penjadwalan).
 *
 * Pemeriksaan sub kegiatan pada tahap modul ANGGARAN: ada rincian, Σ rincian = pagu rincian tersimpan,
 * Σ rincian ≤ pagu indikatif, Σ sumber dana = Σ rincian, tiap sumber dana = Σ rincian yang memakainya,
 * Σ RAK = total tiap rincian. Tahap lain (Renja): pagu indikatif > 0 dan Σ sumber dana = pagu indikatif.
 * Σ rincian < pagu indikatif hanya peringatan (sisa pagu tidak teralokasi).
 */
class PenetapanService
{
    public const STATUS_LOLOS = ['divalidasi', 'ditetapkan', 'dikunci'];

    public const JENIS = ['sub_keg_bl' => 'Sub Kegiatan', 'rka_pendapatan' => 'Pendapatan', 'rka_pembiayaan' => 'Pembiayaan'];

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly JadwalService $jadwal,
    ) {}

    /** Jadwal TA aktif yang dapat ditetapkan (bukan draft), terbaru dulu. */
    public function daftarJadwal(): Collection
    {
        return Jadwal::query()->with('tahap')->where('tahun_anggaran', session('tahun_anggaran'))
            ->where('status', '!=', 'draft')->orderByDesc('waktu_mulai')->get();
    }

    public function cariJadwal(int $id): Jadwal
    {
        return Jadwal::query()->with('tahap')->where('tahun_anggaran', session('tahun_anggaran'))->findOrFail($id);
    }

    /** Tahap anggaran (rincian & RAK wajib) atau bukan. */
    public static function tahapAnggaran(Jadwal $j): bool
    {
        return $j->tahap?->modul === 'ANGGARAN';
    }

    /** @return array{sub_keg_bl: Collection, rka_pendapatan: Collection, rka_pembiayaan: Collection} */
    public function dokumen(Jadwal $j): array
    {
        return [
            'sub_keg_bl' => SubKegBl::query()->where('id_jadwal', $j->id)->with(['unit', 'subKegiatan'])->get(),
            'rka_pendapatan' => RkaPendapatan::query()->where('id_jadwal', $j->id)->with(['unit', 'akun'])->get(),
            'rka_pembiayaan' => RkaPembiayaan::query()->where('id_jadwal', $j->id)->with(['unit', 'akun'])->get(),
        ];
    }

    /**
     * Jumlah dokumen per jenis per status + total APBD.
     *
     * @return array{status: array<string, array<string, int>>, total: array<string, string>}
     */
    public function ringkasan(Jadwal $j, ?array $dokumen = null): array
    {
        $dokumen ??= $this->dokumen($j);
        $status = collect($dokumen)->map(fn ($c) => $c->countBy('status')->all())->all();

        $belanja = $dokumen['sub_keg_bl']->reduce(fn ($t, $m) => bcadd($t, RenjaService::paguAcuan($m), 2), '0');
        $pendapatan = $dokumen['rka_pendapatan']->reduce(fn ($t, $m) => bcadd($t, (string) $m->nilai, 2), '0');
        [$terima, $keluar] = $dokumen['rka_pembiayaan']->partition(fn ($m) => str_starts_with($m->akun->kode_akun, RkaPembiayaanService::ARAH['penerimaan']));
        $terima = $terima->reduce(fn ($t, $m) => bcadd($t, (string) $m->nilai, 2), '0');
        $keluar = $keluar->reduce(fn ($t, $m) => bcadd($t, (string) $m->nilai, 2), '0');
        $surplus = bcsub($pendapatan, $belanja, 2);
        $netto = bcsub($terima, $keluar, 2);

        return [
            'status' => $status,
            'total' => [
                'pendapatan' => $pendapatan, 'belanja' => $belanja, 'surplus' => $surplus,
                'penerimaan' => $terima, 'pengeluaran' => $keluar, 'netto' => $netto, 'silpa' => bcadd($surplus, $netto, 2),
            ],
        ];
    }

    /**
     * Masalah yang menghalangi penetapan dan peringatan, per dokumen.
     *
     * @return array{masalah: array<int, array{jenis: string, dokumen: Model, pesan: array<int, string>}>, peringatan: array<int, array{jenis: string, dokumen: Model, pesan: array<int, string>}>}
     */
    public function periksa(Jadwal $j, ?array $dokumen = null): array
    {
        $dokumen ??= $this->dokumen($j);
        $masalah = $peringatan = [];
        $catat = function (array &$daftar, string $jenis, Model $m, array $pesan) {
            if ($pesan) {
                $daftar[] = ['jenis' => $jenis, 'dokumen' => $m, 'pesan' => $pesan];
            }
        };
        $rp = fn ($v) => RenjaService::rupiah((string) $v);
        $anggaran = self::tahapAnggaran($j);
        $agregat = $anggaran ? $this->agregatRincian($j) : null;
        $dana = DB::table('sub_keg_bl_sumberdana as d')->join('sub_keg_bl as s', 's.id', '=', 'd.id_sub_keg_bl')
            ->join('sumber_dana as sd', 'sd.id', '=', 'd.id_sumber_dana')
            ->where('s.id_jadwal', $j->id)->select('d.id', 'd.id_sub_keg_bl', 'd.nominal', 'sd.nama_dana')->get()->groupBy('id_sub_keg_bl');

        foreach ($dokumen['sub_keg_bl'] as $m) {
            $pesan = $this->pesanStatus($m);
            $baris = $dana[$m->id] ?? collect();
            $totalDana = bcadd((string) $baris->sum('nominal'), '0', 2);

            if (! $anggaran) {
                if (bccomp((string) $m->pagu_indikatif, '0', 2) <= 0) {
                    $pesan[] = 'pagu indikatif belum diisi';
                } elseif (bccomp($totalDana, (string) $m->pagu_indikatif, 2) !== 0) {
                    $pesan[] = sprintf('Σ sumber dana (%s) ≠ pagu indikatif (%s)', $rp($totalDana), $rp($m->pagu_indikatif));
                }
                $catat($masalah, 'sub_keg_bl', $m, $pesan);

                continue;
            }

            $rinci = bcadd((string) ($agregat['total'][$m->id] ?? '0'), '0', 2);
            if (bccomp($rinci, '0', 2) <= 0) {
                $pesan[] = 'belum ada rincian belanja';
            } else {
                if (bccomp($rinci, (string) $m->pagu_rincian, 2) !== 0) {
                    $pesan[] = sprintf('pagu rincian tersimpan (%s) ≠ Σ rincian (%s); simpan ulang salah satu rincian', $rp($m->pagu_rincian), $rp($rinci));
                }
                if (bccomp($rinci, (string) $m->pagu_indikatif, 2) > 0) {
                    $pesan[] = sprintf('Σ rincian (%s) melebihi pagu indikatif (%s)', $rp($rinci), $rp($m->pagu_indikatif));
                }
                if (bccomp($totalDana, $rinci, 2) !== 0) {
                    $pesan[] = sprintf('Σ sumber dana (%s) ≠ Σ rincian (%s)', $rp($totalDana), $rp($rinci));
                }
                foreach ($baris as $d) {
                    $pakai = bcadd((string) ($agregat['dana'][$d->id] ?? '0'), '0', 2);
                    if (bccomp((string) $d->nominal, $pakai, 2) !== 0) {
                        $pesan[] = sprintf('sumber dana %s (%s) ≠ Σ rincian yang memakainya (%s)', $d->nama_dana, $rp($d->nominal), $rp($pakai));
                    }
                }
                if ($n = $agregat['rak'][$m->id] ?? 0) {
                    $pesan[] = "Σ RAK belum sama dengan total rincian pada $n rincian";
                }
                if (bccomp($rinci, (string) $m->pagu_indikatif, 2) < 0) {
                    $catat($peringatan, 'sub_keg_bl', $m, [sprintf('sisa pagu indikatif %s tidak teralokasi (Σ rincian %s, pagu %s)',
                        $rp(bcsub((string) $m->pagu_indikatif, $rinci, 2)), $rp($rinci), $rp($m->pagu_indikatif))]);
                }
            }
            $catat($masalah, 'sub_keg_bl', $m, $pesan);
        }

        foreach (['rka_pendapatan', 'rka_pembiayaan'] as $jenis) {
            foreach ($dokumen[$jenis] as $m) {
                $pesan = $this->pesanStatus($m);
                if (bccomp((string) $m->nilai, '0', 2) <= 0) {
                    $pesan[] = 'nilai harus lebih dari 0';
                }
                $catat($masalah, $jenis, $m, $pesan);
            }
        }

        return ['masalah' => $masalah, 'peringatan' => $peringatan];
    }

    /** divalidasi → ditetapkan untuk semua dokumen jadwal. @return int jumlah dokumen ditetapkan */
    public function tetapkan(Jadwal $j): int
    {
        return DB::transaction(function () use ($j) {
            $j = $this->kunciJadwal($j);
            $dokumen = $this->dokumen($j);

            $masalah = $this->periksa($j, $dokumen)['masalah'];
            if ($masalah) {
                throw new AturanBisnisException(sprintf('Anggaran belum dapat ditetapkan: %d dokumen bermasalah (lihat daftar Pemeriksaan).', count($masalah)));
            }

            $n = $this->jalankanSemua($dokumen, 'divalidasi', 'tetapkan');
            if ($n === 0) {
                throw new AturanBisnisException('Tidak ada dokumen berstatus divalidasi untuk ditetapkan.');
            }

            return $n;
        });
    }

    /** ditetapkan → dikunci untuk semua dokumen, lalu jadwal dikunci. @return int jumlah dokumen dikunci */
    public function kunci(Jadwal $j): int
    {
        return DB::transaction(function () use ($j) {
            $j = $this->kunciJadwal($j);
            $dokumen = $this->dokumen($j);

            $belum = collect($dokumen)->flatten(1)->reject(fn ($m) => in_array($m->status, ['ditetapkan', 'dikunci'], true))->count();
            if ($belum > 0) {
                throw new AturanBisnisException("Masih ada $belum dokumen yang belum ditetapkan.");
            }
            if (collect($dokumen)->flatten(1)->isEmpty()) {
                throw new AturanBisnisException('Jadwal belum memiliki dokumen anggaran.');
            }
            if (! DokumenPenetapan::query()->where('id_jadwal', $j->id)->exists()) {
                throw new AturanBisnisException('Jadwal belum memiliki dokumen penetapan (Perda/Perkada). Catat dulu di menu Penjadwalan → Dokumen Penetapan.');
            }

            $n = $this->jalankanSemua($dokumen, 'ditetapkan', 'kunci');
            $this->jadwal->ubahStatus($j, 'kunci');

            return $n;
        });
    }

    // ------------------------------------------------------------------ bantuan

    /** Jadwal dikunci baris (FOR UPDATE) dan harus berstatus ditutup. */
    private function kunciJadwal(Jadwal $j): Jadwal
    {
        $j = Jadwal::query()->with('tahap')->lockForUpdate()->findOrFail($j->id);
        if ($j->status !== 'ditutup') {
            throw new AturanBisnisException(sprintf('Jadwal harus berstatus Ditutup (saat ini %s). Tutup jadwal di menu Penjadwalan agar tidak ada perubahan input.',
                JadwalService::STATUS[$j->status]));
        }

        return $j;
    }

    private function jalankanSemua(array $dokumen, string $dari, string $aksi): int
    {
        $n = 0;
        foreach (collect($dokumen)->flatten(1) as $m) {
            if ($m->status === $dari) {
                $this->workflow->jalankan($m, $aksi);
                $n++;
            }
        }

        return $n;
    }

    /** @return array<int, string> */
    private function pesanStatus(Model $m): array
    {
        return in_array($m->status, self::STATUS_LOLOS, true) ? []
            : [sprintf('status %s: belum divalidasi TAPD', RenjaService::STATUS[$m->status] ?? $m->status)];
    }

    /**
     * Agregat rincian aktif per sub kegiatan jadwal: total, per baris sumber dana, jumlah rincian dengan Σ RAK ≠ total.
     *
     * @return array{total: array<int, string>, dana: array<int, string>, rak: array<int, int>}
     */
    private function agregatRincian(Jadwal $j): array
    {
        $rincian = fn () => DB::table('rka_rincian as r')
            ->join('rka_kelompok as k', 'k.id', '=', 'r.id_kelompok')
            ->join('sub_keg_bl as s', 's.id', '=', 'k.id_sub_keg_bl')
            ->where('s.id_jadwal', $j->id)->where('r.is_aktif', true)->whereNull('r.deleted_at')->whereNull('k.deleted_at');

        $rak = DB::table('rak_rincian')->groupBy('id_rincian')->selectRaw('id_rincian, SUM(nilai) AS jumlah');

        return [
            'total' => $rincian()->groupBy('k.id_sub_keg_bl')->selectRaw('k.id_sub_keg_bl AS id, SUM(r.total_harga) AS total')->pluck('total', 'id')->all(),
            'dana' => $rincian()->groupBy('r.id_sumberdana_subkeg')->selectRaw('r.id_sumberdana_subkeg AS id, SUM(r.total_harga) AS total')->pluck('total', 'id')->all(),
            'rak' => $rincian()->leftJoinSub($rak, 'rak', 'rak.id_rincian', '=', 'r.id')
                ->whereRaw('COALESCE(rak.jumlah, 0) <> r.total_harga')
                ->groupBy('k.id_sub_keg_bl')->selectRaw('k.id_sub_keg_bl AS id, COUNT(*) AS n')->pluck('n', 'id')->map(fn ($n) => (int) $n)->all(),
        ];
    }
}
