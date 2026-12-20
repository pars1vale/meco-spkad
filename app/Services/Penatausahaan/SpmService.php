<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Penatausahaan\PihakKetiga;
use App\Models\Penatausahaan\Spm;
use App\Models\Penatausahaan\Spp;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Langkah 12c: SPM (F05 daftar + antrian SPP siap SPM, F06 form) — disiapkan PPK-SKPD, diverifikasi, ditandatangani &
 * dikirim ke BUD oleh PA/KPA.
 *
 * Siapkan (PPK-SKPD, status draft): dari SPP 'disetujui' dalam cakupan unit yang belum punya SPM aktif (bukan
 * dibatalkan) — satu SPP satu SPM aktif, dijaga dengan mengunci baris SPP. Unit, jenis, nilai SPM (= nilai SPP),
 * potongan (= Σ potongan SPP) dan nilai bersih disalin dari SPP; yang diisi hanya tanggal SPM (dalam TA, tidak
 * sebelum tanggal SPP). SPP terkunci sejak disetujui, jadi nilai SPM hanya disalin ulang saat disimpan.
 *
 * Alur (config/dokumen_workflow.php): draft → kirim-bud (PA/KPA, pisah tugas dari pembuat; nomor F17 'ajukan'/
 * 'otorisasi'; seluruh aturan diperiksa ulang) | kembalikan ke PPK-SKPD (alasan, tetap draft) ; batal (alasan) dari
 * draft/ditolak — SPP-nya kembali masuk antrian siap SPM (atau dibatalkan bendahara).
 * Langkah 12d: BUD/Kuasa BUD menerima (aturan diperiksa ulang) atau menolak (alasan) SPM yang diajukan; SPM diterima
 * yang SP2D-nya dibatalkan boleh ditolak agar dapat dibatalkan PA/KPA / PPK-SKPD. Hapus hanya draft tanpa nomor.
 */
class SpmService extends MasterDataService
{
    public const STATUS = [
        'draft' => 'Draft', 'diajukan_ke_bud' => 'Diajukan ke BUD', 'diterima_bud' => 'Diterima BUD', 'ditolak' => 'Ditolak BUD',
        'dibatalkan' => 'Dibatalkan',
    ];

    /** Aksi alur: 12c (PA/KPA, PPK-SKPD) & 12d (terima/tolak BUD). */
    public const AKSI = ['kirim-bud', 'kembalikan', 'terima', 'tolak', 'batal'];

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly RekeningSkpdService $rekening,
    ) {}

    protected function model(): string
    {
        return Spm::class;
    }

    public function kolomCari(): array
    {
        return ['spm.nomor_spm', 'spp.nomor_spp', 'spp.uraian', 'unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'spm.id';
    }

    public function query(array $filter = []): Builder
    {
        return Spm::query()->select('spm.*')
            ->join('unit', 'unit.id', '=', 'spm.id_unit')
            ->join('spp', 'spp.id', '=', 'spm.id_spp')
            ->where('spm.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with(['unit', 'spp.pihakKetiga'])
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('spm.jenis', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('spm.status', $v))
            ->when($filter['bulan'] ?? null, fn ($q, $v) => $q->whereMonth('spm.tanggal_spm', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('spm.id_unit', $v));
    }

    public function cari(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    protected function queryHapus(): Builder
    {
        return $this->query();
    }

    public function label(Model $model): string
    {
        return ($model->nomor_spm ?: 'Draft #'.$model->id).' – SPM-'.(SppService::JENIS[$model->jenis] ?? $model->jenis);
    }

    // ------------------------------------------------------------------ antrian SPP siap SPM

    /** SPP disetujui pada TA aktif dalam cakupan unit yang belum punya SPM aktif. */
    public function antrian(string $kata = ''): Builder
    {
        return Spp::query()->select('spp.*')
            ->join('unit', 'unit.id', '=', 'spp.id_unit')
            ->where('spp.tahun_anggaran', $this->tahun())
            ->where('spp.status', 'disetujui')
            ->whereDoesntHave('spmAktif')
            ->aksesUnit()
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => collect(['spp.nomor_spp', 'spp.uraian', 'unit.kode_unit', 'unit.nama_unit'])
                ->each(fn ($k) => $q->orWhere($k, 'like', '%'.addcslashes($kata, '%_\\').'%'))))
            ->orderBy('spp.tanggal_spp')->orderBy('spp.id');
    }

    /** Pilihan SPP pada form SPM (select2). */
    public function opsiSpp(string $kata = ''): \Illuminate\Support\Collection
    {
        return $this->antrian($kata)->with('unit')->limit(30)->get()->map(fn (Spp $s) => ['id' => $s->id, 'text' => $this->labelSpp($s)]);
    }

    public function labelSpp(Spp $spp): string
    {
        return $spp->nomor_spp.' · '.(SppService::JENIS[$spp->jenis] ?? $spp->jenis).' · '.$spp->unit->kode_unit
            .' · Rp '.$this->rupiah((string) $spp->nilai_spp);
    }

    // ------------------------------------------------------------------ siapkan (PPK-SKPD)

    protected function siapkan(array $data, Model $model): array
    {
        /** @var Spm $model */
        if ($model->exists) {
            $this->workflow->pastikanBolehDiubah($model);
            $spp = Spp::query()->findOrFail($model->id_spp);
        } else {
            // baris SPP dikunci: dua PPK yang menyiapkan SPM atas SPP yang sama tidak bisa sama-sama lolos
            $spp = $this->antrian()->lockForUpdate()->find($data['id_spp'] ?? 0)
                ?? throw new AturanBisnisException('SPP harus SPP yang sudah disetujui PPK-SKPD, dalam cakupan unit Anda, dan belum dibuatkan SPM.');
        }

        $this->cekTanggal($spp, (string) $data['tanggal_spm']);

        return ['tanggal_spm' => $data['tanggal_spm'], 'id_spp' => $spp->id, 'id_unit' => $spp->id_unit, 'jenis' => $spp->jenis,
            'tahun_anggaran' => $spp->tahun_anggaran] + $this->nilaiDariSpp($spp);
    }

    protected function cekHapus(Model $model): void
    {
        /** @var Spm $model */
        if ($model->status !== 'draft' || filled($model->nomor_spm)) {
            throw new AturanBisnisException('Hanya SPM draft yang belum bernomor yang dapat dihapus; selainnya dibatalkan.');
        }
    }

    // ------------------------------------------------------------------ alur

    public function jalankan(Spm $spm, string $aksi, ?string $alasan = null): Spm
    {
        if (! in_array($aksi, self::AKSI, true)) {
            abort(404);
        }

        return $this->workflow->jalankan($spm, $aksi, $alasan, function (Spm $d) use ($aksi) {
            if (in_array($aksi, ['kirim-bud', 'terima'], true) && $masalah = $this->periksa($d)) {
                throw new AturanBisnisException('SPM belum dapat '.($aksi === 'terima' ? 'diterima' : 'dikirim ke BUD').': '.$masalah[0]);
            }
            if ($aksi === 'kirim-bud') {
                $d->forceFill(['alasan_tolak' => null]); // catatan "dikembalikan" sebelumnya sudah ditangani
            }
            if ($aksi === 'tolak' && $d->sp2dAktif()->exists()) {
                throw new AturanBisnisException('SPM sudah diterbitkan SP2D; batalkan SP2D-nya terlebih dahulu.');
            }
        });
    }

    public function aksiTersedia(Spm $spm): array
    {
        return array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($spm)));
    }

    /**
     * Seluruh aturan SPM sebelum dikirim ke BUD (juga ditampilkan di halaman rincian).
     *
     * @return list<string>
     */
    public function periksa(Spm $spm): array
    {
        $m = [];
        $spp = Spp::query()->find($spm->id_spp);

        if ($spp === null || $spp->status !== 'disetujui') {
            return ['SPP acuan tidak lagi berstatus disetujui ('.(SppService::STATUS[$spp?->status] ?? 'terhapus').').'];
        }

        try {
            $this->cekTanggal($spp, $spm->tanggal_spm->toDateString());
        } catch (AturanBisnisException $e) {
            $m[] = $e->getMessage();
        }

        $nilai = $this->nilaiDariSpp($spp);
        foreach (['nilai_spm' => 'Nilai SPM', 'nilai_potongan' => 'Potongan SPM'] as $kolom => $teks) {
            if (bccomp((string) $spm->{$kolom}, $nilai[$kolom], 2) !== 0) {
                $m[] = "$teks (Rp {$this->rupiah((string) $spm->{$kolom})}) tidak sama dengan SPP (Rp {$this->rupiah($nilai[$kolom])}); simpan ulang SPM.";
            }
        }

        if (in_array($spp->jenis, SppService::KAS_BENDAHARA, true)
            && $this->rekening->aktif($spp->id_unit, (int) $spp->tahun_anggaran)?->id !== $spp->id_rekening_skpd) {
            $m[] = 'Rekening bendahara pada SPP bukan lagi rekening aktif unit; batalkan SPM & SPP lalu buat ulang.';
        }
        if (SppService::ls($spp->jenis) && ! PihakKetiga::query()->where('active', true)->whereKey($spp->id_pihak_ketiga)->exists()) {
            $m[] = 'Pihak ketiga penerima SPP tidak ditemukan atau sudah nonaktif.';
        }

        return $m;
    }

    // ------------------------------------------------------------------ bantuan

    /** @return array{nilai_spm: string, nilai_potongan: string, nilai_bersih: string} */
    private function nilaiDariSpp(Spp $spp): array
    {
        $bruto = bcadd((string) $spp->nilai_spp, '0', 2);
        $potongan = bcadd((string) ($spp->potongan()->sum('nilai') ?: '0'), '0', 2);

        return ['nilai_spm' => $bruto, 'nilai_potongan' => $potongan, 'nilai_bersih' => bcsub($bruto, $potongan, 2)];
    }

    private function cekTanggal(Spp $spp, string $tanggal): void
    {
        $tahun = (int) $spp->tahun_anggaran;
        if ((int) substr($tanggal, 0, 4) !== $tahun) {
            throw new AturanBisnisException("Tanggal SPM harus dalam TA $tahun.");
        }
        if ($tanggal < $spp->tanggal_spp->toDateString()) {
            throw new AturanBisnisException('Tanggal SPM tidak boleh sebelum tanggal SPP ('.$spp->tanggal_spp->format('d-m-Y').').');
        }
    }

    private function rupiah(string $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
