<?php

namespace App\Services\Penatausahaan;

use App\Models\Organisasi\Unit;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Langkah 13c: Monitoring Sisa Pagu (F15). Membaca posisi per rincian DPA dari SisaPaguService lalu menjumlahkannya
 * per kelompok pilihan:
 *
 *   sub_kegiatan | rekening (sub kegiatan + akun) | sumber_dana | rincian | skpd (rekap seluruh SKPD dalam cakupan)
 *
 * Tiap baris: pagu, realisasi LS, realisasi SPJ, contra pos (pengembalian belanja), realisasi neto, outstanding, sisa, % serapan.
 * Posisi SPD dihitung di tingkat SKPD (SPD diterbitkan per SKPD): Σ SPD kumulatif sah per kunci, pemakaian, sisa.
 * Opsi: unit, semua_sub_unit, per (posisi per tanggal), q (cari).
 */
class MonitoringSisaPaguService
{
    public const KELOMPOK = ['sub_kegiatan' => 'Sub Kegiatan', 'rekening' => 'Rekening', 'sumber_dana' => 'Sumber Dana', 'rincian' => 'Rincian DPA',
        'skpd' => 'Rekap per SKPD'];

    private const NILAI = ['pagu', 'realisasi_ls', 'realisasi_spj', 'contra_pos', 'realisasi', 'outstanding', 'sisa'];

    public function __construct(private readonly SisaPaguService $sisaPagu) {}

    /**
     * @return array{baris: Collection<int, array>, total: array<string, mixed>, spd: ?array{spd: string, terpakai: string, sisa: string}}
     */
    public function hasil(User $user, int $tahun, string $kelompok, ?int $idUnit, array $opsi = []): array
    {
        $opsiDasar = ['tahun' => $tahun, 'per' => $opsi['per'] ?? null];

        if ($kelompok === 'skpd') {
            $baris = $this->skpdDalamCakupan($user, $tahun)->map(function (Unit $skpd) use ($opsiDasar) {
                $r = $this->sisaPagu->rincian($skpd->id, $opsiDasar + ['semua_sub_unit' => true]);

                return $r->isEmpty() ? null : $this->jumlah($r) + ['kunci' => $skpd->id, 'kode' => $skpd->kode_unit, 'nama' => $skpd->nama_unit,
                    'ket' => null] + $this->posisiSpd($r);
            })->filter()->values();

            return ['baris' => $baris, 'total' => $this->jumlah($baris), 'spd' => $this->totalSpd($baris)];
        }

        if ($idUnit === null) {
            return ['baris' => collect(), 'total' => $this->jumlah(collect()), 'spd' => null];
        }

        $skpdPenuh = $this->sisaPagu->rincian($idUnit, $opsiDasar + ['semua_sub_unit' => true]);
        $unit = Unit::query()->find($idUnit);
        $rincian = $skpdPenuh
            ->when(! ($opsi['semua_sub_unit'] ?? false), fn ($c) => $c->filter(fn ($h) => $h['id_unit'] === $idUnit))
            ->when(trim((string) ($opsi['q'] ?? '')) !== '', function ($c) use ($opsi) {
                $q = mb_strtolower(trim($opsi['q']));

                return $c->filter(fn ($h) => str_contains(mb_strtolower($h['kode_sub_kegiatan'].' '.$h['nama_sub_kegiatan'].' '.$h['kode_akun'].' '
                    .$h['nama_akun'].' '.$h['uraian'].' '.$h['sumber_dana']), $q));
            });

        $baris = $kelompok === 'rincian'
            ? $rincian->map(fn ($h) => array_intersect_key($h, array_flip(self::NILAI)) + ['kunci' => $h['id'], 'kode' => $h['kode_akun'], 'nama' => $h['uraian'],
                'ket' => $h['kode_sub_kegiatan'].' '.$h['nama_sub_kegiatan'].' · '.$h['nama_akun'].($h['sumber_dana'] ? ' · '.$h['sumber_dana'] : ''),
                'spd' => $h['spd'], 'sisa_spd' => $h['sisa_spd'], 'tersedia' => $h['tersedia']] + ['serapan' => $this->persen($h['realisasi'], $h['pagu'])])->values()
            : $rincian->groupBy(fn ($h) => match ($kelompok) {
                'rekening' => $h['id_sub_kegiatan'].'|'.$h['id_akun'],
                'sumber_dana' => $h['sumber_dana'] ?? '-',
                default => (string) $h['id_sub_kegiatan'],
            })->map(function (Collection $g, $k) use ($kelompok) {
                $h = $g->first();
                [$kode, $nama, $ket] = match ($kelompok) {
                    'rekening' => [$h['kode_akun'], $h['nama_akun'], $h['kode_sub_kegiatan'].' '.$h['nama_sub_kegiatan']],
                    'sumber_dana' => ['', $h['sumber_dana'] ?? 'Tanpa sumber dana', $g->pluck('id_sub_kegiatan')->unique()->count().' sub kegiatan'],
                    default => [$h['kode_sub_kegiatan'], $h['nama_sub_kegiatan'], $g->count().' rincian'],
                };

                return $this->jumlah($g) + ['kunci' => $k, 'kode' => $kode, 'nama' => $nama, 'ket' => $ket];
            })->sortBy(fn ($r) => $r['kode'].' '.$r['nama'])->values();

        return ['baris' => $baris, 'total' => $this->jumlah($rincian), 'spd' => $skpdPenuh->isEmpty() ? null : $this->posisiSpd($skpdPenuh),
            'unit' => $unit];
    }

    /** @return Collection<int, Unit> SKPD (tanpa induk) dalam cakupan user. */
    public function skpdDalamCakupan(User $user, int $tahun): Collection
    {
        $ids = Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit($user)->get(['id', 'id_induk'])->map(fn ($u) => $u->id_induk ?? $u->id)->unique();

        return Unit::query()->whereIn('id', $ids)->orderBy('kode_unit')->get();
    }

    // ------------------------------------------------------------------ bantuan

    /** @param  Collection<int, array>  $baris */
    private function jumlah(Collection $baris): array
    {
        $t = [];
        foreach (self::NILAI as $k) {
            $t[$k] = $baris->reduce(fn ($c, $r) => bcadd($c, (string) $r[$k], 2), '0.00');
        }
        $t['serapan'] = $this->persen($t['realisasi'], $t['pagu']);

        return $t;
    }

    /** Posisi SPD tingkat SKPD: Σ per kunci SPD (tiap kunci dihitung sekali). @param  Collection<int, array>  $rincianSkpd */
    private function posisiSpd(Collection $rincianSkpd): array
    {
        $perKunci = $rincianSkpd->filter(fn ($h) => $h['kunci_spd'] !== null)->unique('kunci_spd');
        $spd = $perKunci->reduce(fn ($c, $h) => bcadd($c, $h['spd'], 2), '0.00');
        $terpakai = $perKunci->reduce(fn ($c, $h) => bcadd($c, $h['spd_terpakai'], 2), '0.00');

        return ['spd' => $spd, 'terpakai' => $terpakai, 'sisa_spd' => bcsub($spd, $terpakai, 2)];
    }

    private function totalSpd(Collection $baris): array
    {
        $spd = $baris->reduce(fn ($c, $r) => bcadd($c, $r['spd'], 2), '0.00');
        $terpakai = $baris->reduce(fn ($c, $r) => bcadd($c, $r['terpakai'], 2), '0.00');

        return ['spd' => $spd, 'terpakai' => $terpakai, 'sisa_spd' => bcsub($spd, $terpakai, 2)];
    }

    private function persen(string $nilai, string $dari): float
    {
        return bccomp($dari, '0', 2) > 0 ? round((float) bcdiv(bcmul($nilai, '100', 4), $dari, 4), 2) : 0.0;
    }
}
