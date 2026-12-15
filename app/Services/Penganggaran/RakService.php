<?php

namespace App\Services\Penganggaran;

use App\Exceptions\AturanBisnisException;
use App\Models\Penganggaran\RakRincian;
use App\Models\Penganggaran\RkaRincian;
use App\Models\Penganggaran\SubKegBl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Anggaran kas / RAK (langkah 8c): nilai per bulan (1–12) per rincian RKA.
 *
 * Aturan:
 *  - diisi hanya saat gerbang jadwal `allow_rak` terbuka untuk unit dokumen, dan dokumen belum ditetapkan/dikunci
 *    (RAK tidak mengubah nilai rincian, sehingga boleh dilengkapi selama verifikasi TAPD)
 *  - setiap rincian yang disimpan: Σ RAK = total_harga, nilai ≥ 0; bulan bernilai 0 tidak disimpan
 *  - bagi rata: dibagi ke bulan pelaksanaan sub kegiatan (selainnya Januari–Desember), sisa pembulatan ke bulan terakhir
 *  - rincian yang berubah setelah RAK diisi tampil sebagai selisih dan dicek lagi saat penetapan (8f)
 */
class RakService
{
    public const STATUS_TERKUNCI = ['ditetapkan', 'dikunci'];

    public function __construct(private readonly RenjaService $renja) {}

    public function dokumen(int $id): SubKegBl
    {
        return $this->renja->cari($id);
    }

    /** Rincian aktif dokumen beserta RAK-nya, urut kelompok. */
    public function rincian(SubKegBl $m): Collection
    {
        return RkaRincian::query()->whereIn('id_kelompok', $m->kelompok()->select('id'))->where('is_aktif', true)
            ->with(['akun', 'kelompok', 'rak'])
            ->join('rka_kelompok as k', 'k.id', '=', 'rka_rincian.id_kelompok')
            ->select('rka_rincian.*')
            ->orderByRaw('COALESCE(k.id_induk, k.id)')->orderByRaw('k.id_induk IS NOT NULL')->orderBy('k.urutan')
            ->orderBy('rka_rincian.urutan')->orderBy('rka_rincian.id')->get();
    }

    /** Subquery Σ RAK per sub_keg_bl (hanya rincian aktif & belum dihapus), untuk daftar. */
    public static function subqueryTotal(): Builder
    {
        return RakRincian::query()->selectRaw('COALESCE(SUM(rak_rincian.nilai), 0)')
            ->join('rka_rincian as r', 'r.id', '=', 'rak_rincian.id_rincian')
            ->join('rka_kelompok as k', 'k.id', '=', 'r.id_kelompok')
            ->whereColumn('k.id_sub_keg_bl', 'sub_keg_bl.id')
            ->whereNull('r.deleted_at')->whereNull('k.deleted_at')->where('r.is_aktif', true);
    }

    public function bolehUbah(SubKegBl $m): bool
    {
        try {
            $this->pastikanBolehUbah($m);

            return true;
        } catch (AturanBisnisException) {
            return false;
        }
    }

    /**
     * @param  array<int|string, array<int|string, numeric-string|int|float|null>>  $nilai  id_rincian => [bulan => nilai]
     */
    public function simpan(SubKegBl $m, array $nilai): void
    {
        DB::transaction(function () use ($m, $nilai) {
            $m = $this->kunci($m);
            $rincian = $this->rincian($m)->keyBy('id');
            $masalah = [];

            foreach ($nilai as $id => $bulan) {
                $r = $rincian->get((int) $id) ?? throw new AturanBisnisException('Rincian tidak ditemukan pada sub kegiatan ini.');
                $baris = [];
                foreach (range(1, 12) as $b) {
                    $v = bcadd((string) ($bulan[$b] ?? $bulan[(string) $b] ?? '0') ?: '0', '0', 2);
                    if (bccomp($v, '0', 2) < 0) {
                        throw new AturanBisnisException("Nilai RAK \"{$r->nama_komponen}\" tidak boleh negatif.");
                    }
                    $baris[$b] = $v;
                }
                $jumlah = array_reduce($baris, fn ($a, $v) => bcadd($a, $v, 2), '0');
                if (bccomp($jumlah, (string) $r->total_harga, 2) !== 0) {
                    $masalah[] = sprintf('%s: RAK %s, rincian %s', $r->nama_komponen, RenjaService::rupiah($jumlah), RenjaService::rupiah($r->total_harga));

                    continue;
                }
                $this->tulis($r, $baris);
            }

            if ($masalah) {
                throw new AturanBisnisException('Jumlah RAK harus sama dengan total rincian: '.implode('; ', $masalah).'.');
            }
        });
    }

    /**
     * Bagi rata seluruh rincian (atau rincian tertentu) ke bulan pelaksanaan; RAK lama ditimpa.
     *
     * @param  array<int, int>|null  $ids
     */
    public function bagiRata(SubKegBl $m, ?array $ids = null): int
    {
        return DB::transaction(function () use ($m, $ids) {
            $m = $this->kunci($m);
            $daftar = $this->rincian($m)->when($ids !== null, fn ($c) => $c->whereIn('id', $ids));
            foreach ($daftar as $r) {
                $this->tulis($r, self::rata((string) $r->total_harga, $m->waktu_pelaksanaan_start, $m->waktu_pelaksanaan_finish));
            }

            return $daftar->count();
        });
    }

    /**
     * Bagi nilai ke bulan mulai..selesai (default 1..12) dalam sen; sisa ke bulan terakhir.
     *
     * @return array<int, string> bulan 1..12 => nilai
     */
    public static function rata(string $total, ?int $mulai = null, ?int $selesai = null): array
    {
        $mulai = $mulai ?: 1;
        $selesai = ($selesai && $selesai >= $mulai) ? $selesai : 12;
        $n = $selesai - $mulai + 1;
        $sen = bcmul($total, '100', 0);
        $per = bcdiv($sen, (string) $n, 0);
        $hasil = array_fill(1, 12, '0.00');
        foreach (range($mulai, $selesai) as $b) {
            $hasil[$b] = bcdiv($per, '100', 2);
        }
        $hasil[$selesai] = bcdiv(bcsub($sen, bcmul($per, (string) ($n - 1), 0), 0), '100', 2);

        return $hasil;
    }

    /**
     * Rincian yang Σ RAK-nya belum sama dengan total (dipakai halaman & penetapan 8f).
     *
     * @return array<int, string>
     */
    public function masalah(SubKegBl $m): array
    {
        return $this->rincian($m)->map(function (RkaRincian $r) {
            $jumlah = bcadd((string) $r->rak->sum('nilai'), '0', 2);

            return bccomp($jumlah, (string) $r->total_harga, 2) === 0 ? null
                : sprintf('%s: RAK %s, rincian %s', $r->nama_komponen, RenjaService::rupiah($jumlah), RenjaService::rupiah($r->total_harga));
        })->filter()->values()->all();
    }

    public function pastikanBolehUbah(SubKegBl $m): void
    {
        if (in_array($m->status, self::STATUS_TERKUNCI, true)) {
            throw new AturanBisnisException("RAK dokumen berstatus \"{$m->status}\" tidak dapat diubah.");
        }
        $this->renja->cekGerbang($m, 'allow_rak');
    }

    // ------------------------------------------------------------------ bantuan

    private function kunci(SubKegBl $m): SubKegBl
    {
        $m = SubKegBl::query()->lockForUpdate()->with('jadwal')->findOrFail($m->id);
        $this->pastikanBolehUbah($m);

        return $m;
    }

    /** @param  array<int, string>  $baris  bulan => nilai */
    private function tulis(RkaRincian $r, array $baris): void
    {
        foreach ($baris as $b => $v) {
            if (bccomp($v, '0', 2) === 0) {
                $r->rak()->where('bulan', $b)->delete();
            } else {
                $r->rak()->updateOrCreate(['bulan' => $b], ['nilai' => $v]);
            }
        }
    }
}
