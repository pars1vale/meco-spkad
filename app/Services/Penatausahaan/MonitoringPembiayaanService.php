<?php

namespace App\Services\Penatausahaan;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Langkah 12h5: PB03 Monitoring Realisasi Pembiayaan — anggaran vs realisasi per rekening DPA pembiayaan sah (jadwal DPA
 * aktif) dalam cakupan unit user, dipisah penerimaan (6.1) dan pengeluaran (6.2), dan pembiayaan netto (6.1 − 6.2).
 * Angka dari RealisasiPembiayaanService (posisi per tanggal bila 'per' diisi).
 */
class MonitoringPembiayaanService
{
    public const KELOMPOK = ['6.1' => 'Penerimaan Pembiayaan', '6.2' => 'Pengeluaran Pembiayaan'];

    public function __construct(private readonly RealisasiPembiayaanService $realisasi) {}

    /**
     * @param  array{per?: string|null, q?: string|null}  $opsi
     * @return array{kelompok: array<string, array{baris: Collection, total: array<string, string>}>, netto: array<string, string>}
     */
    public function hasil(User $user, int $tahun, array $opsi = []): array
    {
        $baris = $this->realisasi->rekening(['tahun' => $tahun, 'per' => $opsi['per'] ?? null,
            'unit' => $user->aksesSemuaUnit() ? null : $user->unitIdsAkses($tahun)]);
        if (($q = mb_strtolower(trim((string) ($opsi['q'] ?? '')))) !== '') {
            $baris = $baris->filter(fn ($r) => str_contains(mb_strtolower($r['kode_akun'].' '.$r['nama_akun'].' '.$r['uraian']), $q));
        }

        $kelompok = [];
        foreach (self::KELOMPOK as $kode => $judul) {
            $isi = $baris->filter(fn ($r) => str_starts_with($r['kode_akun'], $kode))->values()
                ->map(fn ($r) => $r + ['capaian' => $this->persen($r['realisasi'], $r['anggaran'])]);
            $kelompok[$kode] = ['judul' => $judul, 'baris' => $isi, 'total' => $this->jumlah($isi)];
        }
        $t1 = $kelompok['6.1']['total'];
        $t2 = $kelompok['6.2']['total'];

        return ['kelompok' => $kelompok, 'netto' => [
            'anggaran' => bcsub($t1['anggaran'], $t2['anggaran'], 2),
            'realisasi' => bcsub($t1['realisasi'], $t2['realisasi'], 2),
        ]];
    }

    /** @return array<string, string> */
    private function jumlah(Collection $baris): array
    {
        $t = ['anggaran' => '0.00', 'realisasi' => '0.00', 'proses' => '0.00', 'sisa' => '0.00', 'spd' => '0.00'];
        foreach ($baris as $r) {
            foreach ($t as $k => $v) {
                $t[$k] = bcadd($v, (string) ($r[$k] ?? '0'), 2);
            }
        }
        $t['capaian'] = $this->persen($t['realisasi'], $t['anggaran']);

        return $t;
    }

    private function persen(string $a, string $b): string
    {
        return bccomp($b, '0', 2) > 0 ? bcdiv(bcmul($a, '100', 4), $b, 2) : '0.00';
    }
}
