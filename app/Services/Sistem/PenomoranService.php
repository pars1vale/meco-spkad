<?php

namespace App\Services\Sistem;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Sistem\Penomoran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor resmi dokumen penatausahaan (F17).
 *
 * Tabel penomoran berisi dua jenis baris:
 *  - TEMPLATE: id_unit NULL dan periode_berjalan NULL. Satu per (tahun, jenis_dokumen), diatur lewat menu F17.
 *    Menyimpan format, cakupan, reset_periode, diberikan_saat. Untuk cakupan global + reset tahunan,
 *    template sekaligus menjadi counter.
 *  - COUNTER: dibuat otomatis per unit (cakupan unit) dan/atau per bulan (reset bulanan). Hanya
 *    nomor_terakhir yang dipakai; format selalu dibaca dari template, jadi perubahan format di F17
 *    langsung berlaku.
 *
 * Tanpa celah & tidak dipakai ulang: nomor diambil di dalam transaksi yang sama dengan perubahan status,
 * dengan baris TEMPLATE dikunci (lockForUpdate) lebih dulu. Semua penomoran satu jenis dokumen per tahun
 * jadi berurutan, termasuk pembuatan baris counter baru (UNIQUE tidak melindungi baris dengan NULL).
 * Bila transaksi gagal, nomor ikut batal.
 */
class PenomoranService
{
    public const TOKEN = ['{URUT}', '{TAHUN}', '{BULAN}', '{BULAN_ROMAWI}', '{KODE_UNIT}', '{JENIS}'];

    /** jenis_dokumen => [kolom nomor, kolom tanggal (null = hari ini), kolom unit] */
    private const DOKUMEN = [
        'spd' => ['nomor_spd', 'tanggal_dibuat', 'id_unit'],
        'spp' => ['nomor_spp', 'tanggal_spp', 'id_unit'],
        'spm' => ['nomor_spm', 'tanggal_spm', 'id_unit'],
        'sp2d' => ['nomor_sp2d', 'tanggal_sp2d', 'id_unit_bud'],
        'spj' => ['nomor_spj', null, 'id_unit'],
        'tbp' => ['nomor_tbp', 'tanggal_tbp', 'id_unit'],
        'sts' => ['nomor_sts', 'tanggal_sts', 'id_unit'],
        'penerimaan_pembiayaan' => ['nomor', 'tanggal', 'id_unit'],
    ];

    private const ROMAWI = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public static function mendukung(string $jenisDokumen): bool
    {
        return isset(self::DOKUMEN[$jenisDokumen]);
    }

    /**
     * Beri nomor bila dokumen belum bernomor dan template tahun itu memakai salah satu $momen.
     * Wajib dipanggil di dalam DB::transaction. Mengisi nomor_urut + kolom nomor (forceFill, belum save()).
     *
     * @param  array<int, string>  $momen  nilai penomoran.diberikan_saat yang dilayani pemanggil
     * @return string|null nomor yang diberikan, atau null bila belum saatnya / sudah bernomor
     */
    public function berikan(Model $dokumen, array $momen): ?string
    {
        $jenis = $dokumen->getMorphClass();
        [$kolomNomor, $kolomTanggal, $kolomUnit] = self::DOKUMEN[$jenis]
            ?? throw new \LogicException("Dokumen '$jenis' tidak memakai penomoran.");

        if (DB::transactionLevel() === 0) {
            throw new \LogicException('PenomoranService::berikan() harus dipanggil di dalam DB::transaction.');
        }

        if (filled($dokumen->{$kolomNomor})) {
            return null;
        }

        $tahun = (int) $dokumen->tahun_anggaran;
        $template = $this->template($tahun, $jenis, kunci: true);

        if (! in_array($template->diberikan_saat, $momen, true)) {
            return null;
        }

        $tanggal = Carbon::parse($kolomTanggal ? ($dokumen->{$kolomTanggal} ?? now()) : now());
        $idUnit = $dokumen->{$kolomUnit};
        $counter = $this->counter($template, $idUnit, $tanggal);

        $urut = $counter->nomor_terakhir + 1;
        $counter->forceFill(['nomor_terakhir' => $urut])->save();

        $nomor = $this->susun($template, $urut, $tahun, $tanggal, $idUnit, $this->jenisDokumen($dokumen));
        $dokumen->forceFill(['nomor_urut' => $urut, $kolomNomor => $nomor]);

        return $nomor;
    }

    /**
     * Contoh nomor untuk layar F17 (tidak menaikkan counter). Cakupan per unit tanpa $idUnit:
     * urutan dihitung dari 1 dan {KODE_UNIT} ditampilkan sebagai [KODE-UNIT].
     */
    public function pratinjau(Penomoran $template, ?int $idUnit = null, ?Carbon $tanggal = null, ?string $jenis = null): string
    {
        $tanggal ??= now();

        if ($template->cakupan === 'unit' && $idUnit === null) {
            $template = (clone $template)->forceFill(['format_nomor' => str_replace('{KODE_UNIT}', '[KODE-UNIT]', $template->format_nomor)]);
            $counter = null;
        } else {
            $counter = $this->cariCounter($template, $idUnit, $tanggal);
        }

        return $this->susun(
            $template,
            ($counter?->nomor_terakhir ?? 0) + 1,
            (int) $template->tahun_anggaran,
            $tanggal,
            $idUnit,
            $jenis ?? ($template->jenis_dokumen === 'spj' ? 'UP_GU' : 'LS'),
        );
    }

    /** Pesan galat untuk FormRequest F17, atau null bila format sah. */
    public static function validasiFormat(string $format): ?string
    {
        if (! str_contains($format, '{URUT}')) {
            return 'Format nomor wajib memuat {URUT}.';
        }

        preg_match_all('/\{[^}]*\}/', $format, $m);
        $asing = array_diff($m[0], self::TOKEN);

        return $asing ? 'Token tidak dikenal: '.implode(', ', $asing).'. Token yang tersedia: '.implode(' ', self::TOKEN).'.' : null;
    }

    /** Template (baris pengaturan F17) untuk tahun & jenis dokumen. */
    public function template(int $tahun, string $jenis, bool $kunci = false): Penomoran
    {
        $query = Penomoran::query()
            ->where('tahun_anggaran', $tahun)
            ->where('jenis_dokumen', $jenis)
            ->whereNull('id_unit')
            ->whereNull('periode_berjalan');

        if ($kunci) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw new AturanBisnisException(sprintf(
            'Format penomoran %s TA %d belum diatur. Atur di Pengaturan › Penomoran Dokumen.',
            strtoupper($jenis),
            $tahun,
        ));
    }

    private function counter(Penomoran $template, ?int $idUnit, Carbon $tanggal): Penomoran
    {
        $kunci = $this->kunciCounter($template, $idUnit, $tanggal);

        if ($kunci === [null, null]) {
            return $template;
        }

        // Aman dari balapan: template sudah dikunci oleh transaksi ini.
        return $this->cariCounter($template, $idUnit, $tanggal, kunci: true)
            ?? tap(new Penomoran)->forceFill([
                'tahun_anggaran' => $template->tahun_anggaran,
                'jenis_dokumen' => $template->jenis_dokumen,
                'cakupan' => $template->cakupan,
                'id_unit' => $kunci[0],
                'format_nomor' => $template->format_nomor,
                'panjang_urut' => $template->panjang_urut,
                'reset_periode' => $template->reset_periode,
                'periode_berjalan' => $kunci[1],
                'diberikan_saat' => $template->diberikan_saat,
                'nomor_terakhir' => 0,
            ]);
    }

    private function cariCounter(Penomoran $template, ?int $idUnit, Carbon $tanggal, bool $kunci = false): ?Penomoran
    {
        [$unit, $periode] = $this->kunciCounter($template, $idUnit, $tanggal);

        if ($unit === null && $periode === null) {
            return $template;
        }

        $query = Penomoran::query()
            ->where('tahun_anggaran', $template->tahun_anggaran)
            ->where('jenis_dokumen', $template->jenis_dokumen)
            ->when($unit === null, fn ($q) => $q->whereNull('id_unit'), fn ($q) => $q->where('id_unit', $unit))
            ->when($periode === null, fn ($q) => $q->whereNull('periode_berjalan'), fn ($q) => $q->where('periode_berjalan', $periode));

        return $kunci ? $query->lockForUpdate()->first() : $query->first();
    }

    /** @return array{0: int|null, 1: string|null} [id_unit, periode_berjalan] baris counter */
    private function kunciCounter(Penomoran $template, ?int $idUnit, Carbon $tanggal): array
    {
        if ($template->cakupan === 'unit' && $idUnit === null) {
            throw new AturanBisnisException('Penomoran per unit membutuhkan unit pada dokumen.');
        }

        return [
            $template->cakupan === 'unit' ? $idUnit : null,
            $template->reset_periode === 'bulanan' ? $tanggal->format('Ym') : null,
        ];
    }

    private function susun(Penomoran $template, int $urut, int $tahun, Carbon $tanggal, ?int $idUnit, ?string $jenis): string
    {
        $format = $template->format_nomor;

        return strtr($format, [
            '{URUT}' => str_pad((string) $urut, (int) $template->panjang_urut, '0', STR_PAD_LEFT),
            '{TAHUN}' => (string) $tahun,
            '{BULAN}' => $tanggal->format('m'),
            '{BULAN_ROMAWI}' => self::ROMAWI[$tanggal->month],
            '{KODE_UNIT}' => str_contains($format, '{KODE_UNIT}') && $idUnit ? (string) Unit::query()->whereKey($idUnit)->value('kode_unit') : '',
            '{JENIS}' => (string) $jenis,
        ]);
    }

    private function jenisDokumen(Model $dokumen): ?string
    {
        return $dokumen->getAttribute('jenis') ?? ($dokumen->getMorphClass() === 'sp2d' ? $dokumen->spm?->jenis : null);
    }
}
