<?php

namespace App\Services\Spd;

use App\Exceptions\AturanBisnisException;
use App\Models\Spd\KebijakanSpd;
use App\Models\Spd\PenerbitanSpd;
use App\Models\Spd\PeriodeSpd;
use App\Models\Spd\Spd;
use Illuminate\Support\Facades\DB;

/**
 * F16 Kebijakan SPD per tahun anggaran: periode (bulan/triwulan/semester) dan level penerbitan (level input
 * rincian: SKPD, program, kegiatan, sub kegiatan, rekening). Satu baris per TA (UNIQUE tahun_anggaran).
 * Terkunci begitu TA itu memiliki SPD yang tidak dibatalkan, karena periode & level rincian SPD mengikutinya.
 */
class KebijakanSpdService
{
    /** nama_periode_spd (huruf kecil) => [spd.jenis_periode, jumlah bulan per periode] */
    public const PERIODE = ['bulan' => ['bulan', 1], 'triwulan' => ['triwulan', 3], 'semester' => ['semester', 6]];

    /** kata kunci nama_penerbitan_spd => spd_rincian.level */
    public const LEVEL = ['skpd' => 'unit', 'program' => 'program', 'sub kegiatan' => 'sub_kegiatan', 'kegiatan' => 'kegiatan', 'rekening' => 'rekening'];

    public const LABEL_LEVEL = ['unit' => 'SKPD', 'program' => 'Program', 'kegiatan' => 'Kegiatan', 'sub_kegiatan' => 'Sub Kegiatan', 'rekening' => 'Rekening'];

    public const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    private const ROMAWI = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public function kebijakan(?int $tahun = null): ?KebijakanSpd
    {
        return KebijakanSpd::query()->with(['periodeSpd', 'penerbitanSpd'])->where('tahun_anggaran', $tahun ?? $this->tahun())->first();
    }

    /** Kebijakan TA berjalan; galat bila belum diatur. */
    public function wajib(?int $tahun = null): KebijakanSpd
    {
        $tahun ??= $this->tahun();

        return $this->kebijakan($tahun) ?? throw new AturanBisnisException("Kebijakan SPD TA $tahun belum diatur. Atur di menu SPD → Kebijakan SPD.");
    }

    public function terkunci(?int $tahun = null): bool
    {
        return Spd::query()->where('tahun_anggaran', $tahun ?? $this->tahun())->where('status', '!=', 'dibatalkan')->exists();
    }

    public function simpan(int $idPeriode, int $idPenerbitan): KebijakanSpd
    {
        return DB::transaction(function () use ($idPeriode, $idPenerbitan) {
            $tahun = $this->tahun();
            $ada = KebijakanSpd::query()->where('tahun_anggaran', $tahun)->lockForUpdate()->first();
            $periode = PeriodeSpd::query()->findOrFail($idPeriode);
            $penerbitan = PenerbitanSpd::query()->findOrFail($idPenerbitan);
            self::jenisPeriode($periode);
            self::level($penerbitan);

            $berubah = ! $ada || (int) $ada->id_periode_spd !== $idPeriode || (int) $ada->id_penerbitan_spd !== $idPenerbitan;
            if ($berubah && $this->terkunci($tahun)) {
                throw new AturanBisnisException("Kebijakan SPD TA $tahun terkunci karena sudah ada SPD. Batalkan semua SPD TA ini lebih dulu bila kebijakan harus diubah.");
            }

            $k = $ada ?? new KebijakanSpd(['tahun_anggaran' => $tahun]);
            $k->fill(['id_periode_spd' => $idPeriode, 'id_penerbitan_spd' => $idPenerbitan])->save();

            return $k->load(['periodeSpd', 'penerbitanSpd']);
        });
    }

    /** spd.jenis_periode dari master periode. */
    public static function jenisPeriode(PeriodeSpd $p): string
    {
        return self::PERIODE[strtolower(trim($p->nama_periode_spd))][0]
            ?? throw new AturanBisnisException("Periode SPD \"{$p->nama_periode_spd}\" tidak dikenal (harus Bulan, Triwulan, atau Semester).");
    }

    /** spd_rincian.level dari master penerbitan (dicocokkan dari yang paling spesifik). */
    public static function level(PenerbitanSpd $p): string
    {
        $nama = strtolower($p->nama_penerbitan_spd);
        foreach (self::LEVEL as $kata => $level) {
            if (str_contains($nama, $kata)) {
                return $level;
            }
        }

        throw new AturanBisnisException("Level penerbitan SPD \"{$p->nama_penerbitan_spd}\" tidak dikenal.");
    }

    /**
     * Daftar periode satu kebijakan.
     *
     * @return array<int, array{urutan: int, nama: string, awal: int, akhir: int}> urutan => periode
     */
    public static function daftarPeriode(KebijakanSpd $k): array
    {
        $jenis = self::jenisPeriode($k->periodeSpd);
        $panjang = self::PERIODE[$jenis][1];
        $hasil = [];
        for ($i = 1; $i <= 12 / $panjang; $i++) {
            $awal = ($i - 1) * $panjang + 1;
            $akhir = $i * $panjang;
            $nama = $jenis === 'bulan' ? self::BULAN[$i] : ucfirst($jenis).' '.self::ROMAWI[$i];
            $hasil[$i] = ['urutan' => $i, 'nama' => $nama, 'awal' => $awal, 'akhir' => $akhir,
                'teks' => $nama.($jenis === 'bulan' ? '' : ' ('.self::BULAN[$awal].' – '.self::BULAN[$akhir].')')];
        }

        return $hasil;
    }

    /** Teks periode satu SPD, mis. "Triwulan I (Januari – Maret)". */
    public static function teksPeriode(Spd $spd): string
    {
        $nama = $spd->jenis_periode === 'bulan' ? self::BULAN[$spd->urutan_periode] : ucfirst($spd->jenis_periode).' '.self::ROMAWI[$spd->urutan_periode];

        return $spd->jenis_periode === 'bulan' ? $nama : $nama.' ('.self::BULAN[$spd->periode_bulan_awal].' – '.self::BULAN[$spd->periode_bulan_akhir].')';
    }

    /** Jumlah SPD sah (diotorisasi/dikunci) per urutan periode TA berjalan. @return array<int, int> */
    public function jumlahSah(): array
    {
        return Spd::query()->where('tahun_anggaran', $this->tahun())->whereIn('status', ['diotorisasi_bud', 'dikunci'])
            ->groupBy('urutan_periode')->selectRaw('urutan_periode, COUNT(*) AS n')->pluck('n', 'urutan_periode')
            ->map(fn ($n) => (int) $n)->all();
    }

    private function tahun(): int
    {
        return (int) session('tahun_anggaran', now()->year);
    }
}
