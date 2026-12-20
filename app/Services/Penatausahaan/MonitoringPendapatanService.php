<?php

namespace App\Services\Penatausahaan;

use App\Models\Organisasi\Unit;
use App\Models\User;
use App\Services\Dpa\DpaService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 12g5: Monitoring Realisasi Pendapatan (P05). Membaca posisi per rekening dari RealisasiPendapatanService lalu:
 *
 *   rekening : baris per rekening pendapatan satu unit
 *   skpd     : rekap per unit ber-DPA pendapatan sah dalam cakupan user (bawaan pengguna semua unit)
 *
 * Kolom: anggaran, TBP diterima bendahara, belum disetor, STS dalam proses, realisasi (STS diterima BUD), sisa target
 * (anggaran − realisasi, negatif = melampaui target), % capaian. Opsi: per (posisi per tanggal), q (cari rekening).
 */
class MonitoringPendapatanService
{
    public const KELOMPOK = ['rekening' => 'Rekening Pendapatan', 'skpd' => 'Rekap per Unit'];

    private const NILAI = ['anggaran', 'tbp', 'belum_setor', 'proses_setor', 'realisasi'];

    public function __construct(
        private readonly RealisasiPendapatanService $pendapatan,
        private readonly SisaPaguService $sisaPagu,
    ) {}

    /** @return array{baris: Collection<int, array>, total: array<string, mixed>} */
    public function hasil(User $user, int $tahun, string $kelompok, ?int $idUnit, array $opsi = []): array
    {
        $dasar = ['tahun' => $tahun, 'per' => $opsi['per'] ?? null];

        if ($kelompok === 'skpd') {
            $baris = $this->unitBerDpa($user, $tahun)->map(function (Unit $u) use ($dasar) {
                return $this->jumlah($this->pendapatan->rekening($u->id, $dasar)) + ['kunci' => $u->id, 'kode' => $u->kode_unit, 'nama' => $u->nama_unit, 'ket' => null];
            })->values();

            return ['baris' => $baris, 'total' => $this->jumlah($baris)];
        }

        $rekening = $idUnit ? $this->pendapatan->rekening($idUnit, $dasar) : collect();
        if (($q = mb_strtolower(trim((string) ($opsi['q'] ?? '')))) !== '') {
            $rekening = $rekening->filter(fn ($r) => str_contains(mb_strtolower($r['kode_akun'].' '.$r['nama_akun'].' '.$r['uraian']), $q));
        }
        $baris = $rekening->map(fn ($r) => array_intersect_key($r, array_flip(self::NILAI)) + ['sisa' => bcsub($r['anggaran'], $r['realisasi'], 2),
            'capaian' => $r['capaian'], 'kunci' => $r['id_akun'], 'kode' => $r['kode_akun'], 'nama' => $r['nama_akun'], 'ket' => $r['uraian']])->values();

        return ['baris' => $baris, 'total' => $this->jumlah($baris)];
    }

    /** Unit dalam cakupan yang memiliki DPA pendapatan sah pada jadwal DPA aktif. @return Collection<int, Unit> */
    public function unitBerDpa(User $user, int $tahun): Collection
    {
        $jadwal = $this->sisaPagu->jadwalDpaAktif($tahun);
        if ($jadwal === null) {
            return collect();
        }
        $ids = DB::table('dpa')->where('id_jadwal', $jadwal->id)->where('jenis', 'pendapatan')->whereIn('status', DpaService::STATUS_SAH)
            ->whereNull('deleted_at')->distinct()->pluck('id_unit');

        return Unit::query()->whereIn('id', $ids)->aksesUnit($user)->orderBy('kode_unit')->get();
    }

    private function jumlah(Collection $baris): array
    {
        $t = [];
        foreach (self::NILAI as $k) {
            $t[$k] = $baris->reduce(fn ($c, $r) => bcadd($c, (string) $r[$k], 2), '0.00');
        }
        $t['sisa'] = bcsub($t['anggaran'], $t['realisasi'], 2);
        $t['capaian'] = bccomp($t['anggaran'], '0', 2) > 0 ? round((float) bcdiv(bcmul($t['realisasi'], '100', 4), $t['anggaran'], 4), 2) : 0.0;

        return $t;
    }
}
