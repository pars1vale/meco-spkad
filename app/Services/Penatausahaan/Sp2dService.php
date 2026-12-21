<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Penatausahaan\PihakKetiga;
use App\Models\Penatausahaan\Rkud;
use App\Models\Penatausahaan\Sp2d;
use App\Models\Penatausahaan\Spm;
use App\Models\Sistem\DokumenPenandatangan;
use App\Services\Kepegawaian\PejabatService;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Langkah 12d: SP2D (F07 antrian SPM & daftar SP2D, F08 penerbitan, F08b pencairan, F08c pembatalan).
 *
 * Antrian (di atas Daftar SP2D):
 *  - SPM menunggu BUD: SPM 'diajukan_ke_bud' → terima / tolak (aksi SPM, SpmService).
 *  - SPM siap SP2D: SPM 'diterima_bud' TA aktif tanpa SP2D aktif (bukan dibatalkan).
 *
 * Terbitkan (BUD / Kuasa BUD; SP2D lahir berstatus 'diterbitkan' lewat DokumenWorkflowService::catatPembuatan, nomor
 * resmi F17 saat itu juga): baris SPM dikunci, satu SPM satu SP2D aktif. Yang diisi hanya tanggal SP2D (dalam TA, tidak
 * sebelum tanggal SPM) dan RKUD sumber dana. Nilai bruto/potongan/netto disalin dari SPM; tujuan bayar dari SPP:
 * LS → pihak ketiga (aktif, rekening bank lengkap), UP/GU/TU → rekening bendahara (masih rekening aktif unit). Pelaku
 * wajib pejabat BUD / Kuasa BUD aktif: unit BUD = unit jabatannya; snapshot penandatangan disimpan di
 * dokumen_penandatangan. SP2D tidak dapat diubah atau dihapus.
 *
 * Alur: diterbitkan → cairkan (tanggal cair ≥ tanggal SP2D & ≤ hari ini, no. referensi bank wajib) | batal (alasan;
 * nilai kembali ke sisa pagu, SPM kembali ke antrian siap SP2D: terbitkan ulang atau tolak). SP2D dicairkan final.
 * Realisasi (SisaPaguService, KontrakService): LS diakui saat SP2D diterbitkan/dicairkan.
 */
class Sp2dService extends MasterDataService
{
    public const STATUS = ['diterbitkan' => 'Diterbitkan', 'dicairkan' => 'Dicairkan', 'dibatalkan' => 'Dibatalkan'];

    public const AKSI = ['cairkan', 'batal'];

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly SpmService $spm,
        private readonly PejabatService $pejabat,
    ) {}

    protected function model(): string
    {
        return Sp2d::class;
    }

    public function kolomCari(): array
    {
        return ['sp2d.nomor_sp2d', 'spm.nomor_spm', 'spp.nomor_spp', 'spp.uraian', 'unit.kode_unit', 'unit.nama_unit', 'sp2d.no_ref_bank'];
    }

    public function urutDefault(): ?string
    {
        return 'sp2d.id';
    }

    public function query(array $filter = []): Builder
    {
        return Sp2d::query()->select('sp2d.*')
            ->join('spm', 'spm.id', '=', 'sp2d.id_spm')
            ->join('spp', 'spp.id', '=', 'spm.id_spp')
            ->join('unit', 'unit.id', '=', 'spm.id_unit')
            ->where('sp2d.tahun_anggaran', $this->tahun())
            ->whereIn('spm.id', Spm::query()->aksesUnit()->select('spm.id'))
            ->with(['spm.unit', 'spm.spp', 'pihakKetiga', 'rekeningSkpd.bank', 'rkud.bank'])
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('spm.jenis', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('sp2d.status', $v))
            ->when($filter['bulan'] ?? null, fn ($q, $v) => $q->whereMonth('sp2d.tanggal_sp2d', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('spm.id_unit', $v))
            ->when($filter['rkud'] ?? null, fn ($q, $v) => $q->where('sp2d.id_rkud', $v));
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
        /** @var Sp2d $model */
        return ($model->nomor_sp2d ?: '#'.$model->id).' – SP2D-'.(SppService::JENIS[$model->spm->jenis] ?? $model->spm->jenis);
    }

    // ------------------------------------------------------------------ antrian

    /** SPM yang diajukan ke BUD (menunggu diterima / ditolak). */
    public function menungguBud(): Builder
    {
        return $this->spmTa()->where('spm.status', 'diajukan_ke_bud')->orderBy('spm.tanggal_spm')->orderBy('spm.id');
    }

    /** SPM diterima BUD pada TA aktif yang belum punya SP2D aktif. */
    public function antrian(string $kata = ''): Builder
    {
        return $this->spmTa()->where('spm.status', 'diterima_bud')->whereDoesntHave('sp2dAktif')
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => collect(['spm.nomor_spm', 'spp.nomor_spp', 'spp.uraian', 'unit.kode_unit', 'unit.nama_unit'])
                ->each(fn ($k) => $q->orWhere($k, 'like', '%'.addcslashes($kata, '%_\\').'%'))))
            ->orderBy('spm.tanggal_spm')->orderBy('spm.id');
    }

    /** Pilihan SPM pada form SP2D (select2). */
    public function opsiSpm(string $kata = ''): Collection
    {
        return $this->antrian($kata)->with('unit')->limit(30)->get()->map(fn (Spm $s) => ['id' => $s->id, 'text' => $this->labelSpm($s)]);
    }

    public function labelSpm(Spm $spm): string
    {
        return $spm->nomor_spm.' · '.(SppService::JENIS[$spm->jenis] ?? $spm->jenis).' · '.$spm->unit->kode_unit
            .' · netto Rp '.$this->rupiah((string) $spm->nilai_bersih);
    }

    /** @return Collection<int, string> RKUD untuk pilihan sumber dana: [id => label] */
    public function opsiRkud(): Collection
    {
        return Rkud::query()->with('bank')->orderBy('nama_rekening')->get()
            ->mapWithKeys(fn (Rkud $r) => [$r->id => $r->nama_rekening.' – '.$r->bank->nama_bank.' '.$r->nomor_rekening]);
    }

    private function spmTa(): Builder
    {
        return Spm::query()->select('spm.*')
            ->join('unit', 'unit.id', '=', 'spm.id_unit')
            ->join('spp', 'spp.id', '=', 'spm.id_spp')
            ->where('spm.tahun_anggaran', $this->tahun())
            ->aksesUnit();
    }

    // ------------------------------------------------------------------ terbitkan (F08)

    protected function siapkan(array $data, Model $model): array
    {
        if ($model->exists) {
            throw new AturanBisnisException('SP2D yang sudah diterbitkan tidak dapat diubah; batalkan lalu terbitkan ulang.');
        }

        // baris SPM dikunci: dua penerbitan atas SPM yang sama tidak bisa sama-sama lolos
        /** @var Spm|null $spm */
        $spm = $this->antrian()->lockForUpdate()->find($data['id_spm'] ?? 0)
            ?? throw new AturanBisnisException('SPM harus SPM yang sudah diterima BUD dan belum diterbitkan SP2D.');
        $spm->load('spp');

        if ($masalah = $this->spm->periksa($spm)) {
            throw new AturanBisnisException('SP2D belum dapat diterbitkan: '.$masalah[0]);
        }
        $this->cekTanggalSp2d($spm, (string) $data['tanggal_sp2d']);

        Rkud::query()->whereKey($data['id_rkud'] ?? 0)->exists()
            ?: throw new AturanBisnisException('RKUD sumber dana tidak ditemukan.');

        $ls = SppService::ls($spm->jenis);
        if ($ls) {
            $pihak = PihakKetiga::query()->where('active', true)->find($spm->spp->id_pihak_ketiga);
            if ($pihak === null || blank($pihak->id_bank) || blank($pihak->no_rekening)) {
                throw new AturanBisnisException('Rekening bank pihak ketiga penerima belum lengkap; lengkapi di menu Pihak Ketiga.');
            }
        }

        [$pejabat, $dilewati] = $this->pejabat->penandatanganPelaku(['KUASA_BUD', 'BUD'], (int) $spm->tahun_anggaran);
        $pejabat ?? throw new AturanBisnisException('Anda belum ditetapkan sebagai Kuasa BUD / BUD aktif. Tetapkan di menu Pengaturan → Pejabat Pengelola Keuangan.');

        return [
            'tahun_anggaran' => $spm->tahun_anggaran,
            'id_spm' => $spm->id,
            'id_unit_bud' => $pejabat->id_unit,
            'id_rkud' => (int) $data['id_rkud'],
            'id_pihak_ketiga' => $ls ? $spm->spp->id_pihak_ketiga : null,
            'id_rekening_skpd' => $ls ? null : $spm->spp->id_rekening_skpd,
            'tanggal_sp2d' => $data['tanggal_sp2d'],
            'nilai_brutto' => (string) $spm->nilai_spm,
            'nilai_potongan' => (string) $spm->nilai_potongan,
            'nilai_netto' => (string) $spm->nilai_bersih,
            '_pejabat' => $pejabat,
            '_dilewati' => $dilewati,
        ];
    }

    /** Di dalam transaksi simpan(): status 'diterbitkan', nomor resmi, approval_log & snapshot penandatangan. */
    protected function setelahSimpan(Model $model, array $data): void
    {
        /** @var Sp2d $model */
        if ($data['_dilewati'] ?? false) {
            $this->workflow->tandaiDilewati('pejabat');
        }
        $this->workflow->catatPembuatan($model, 'terbitkan');

        $pejabat = $data['_pejabat'];
        DokumenPenandatangan::query()->create([
            'dokumen_type' => 'sp2d', 'dokumen_id' => $model->id, 'peran' => $pejabat->jabatan->kode === 'BUD' ? 'bud' : 'kuasa_bud',
            'id_pegawai' => $pejabat->id_pegawai, 'nama' => $pejabat->pegawai->pegawaiProfil->nama, 'nip' => $pejabat->pegawai->pegawaiProfil->nip,
            'jabatan' => $pejabat->jabatan->nama_jabatan, 'tanggal' => $model->tanggal_sp2d,
        ]);
    }

    protected function cekHapus(Model $model): void
    {
        throw new AturanBisnisException('SP2D tidak dapat dihapus; batalkan dengan alasan.');
    }

    // ------------------------------------------------------------------ cairkan (F08b) & batal (F08c)

    /** @param  array{alasan?: ?string, tanggal_cair?: ?string, no_ref_bank?: ?string}  $data */
    public function jalankan(Sp2d $sp2d, string $aksi, array $data = []): Sp2d
    {
        if (! in_array($aksi, self::AKSI, true)) {
            abort(404);
        }

        return $this->workflow->jalankan($sp2d, $aksi, $data['alasan'] ?? null, function (Sp2d $d) use ($aksi, $data) {
            if ($aksi === 'cairkan') {
                $tanggal = (string) ($data['tanggal_cair'] ?? '');
                $ref = trim((string) ($data['no_ref_bank'] ?? ''));
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $ref === '') {
                    throw new AturanBisnisException('Tanggal cair dan nomor referensi bank wajib diisi.');
                }
                if ($tanggal < $d->tanggal_sp2d->toDateString()) {
                    throw new AturanBisnisException('Tanggal cair tidak boleh sebelum tanggal SP2D ('.$d->tanggal_sp2d->format('d-m-Y').').');
                }
                if ($tanggal > now()->toDateString()) {
                    throw new AturanBisnisException('Tanggal cair tidak boleh melewati hari ini.');
                }
                $d->forceFill(['tanggal_cair' => $tanggal, 'no_ref_bank' => mb_substr($ref, 0, 100)]);
            }
        });
    }

    public function aksiTersedia(Sp2d $sp2d): array
    {
        return array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($sp2d)));
    }

    // ------------------------------------------------------------------ bantuan

    private function cekTanggalSp2d(Spm $spm, string $tanggal): void
    {
        $tahun = (int) $spm->tahun_anggaran;
        if ((int) substr($tanggal, 0, 4) !== $tahun) {
            throw new AturanBisnisException("Tanggal SP2D harus dalam TA $tahun.");
        }
        if ($tanggal < $spm->tanggal_spm->toDateString()) {
            throw new AturanBisnisException('Tanggal SP2D tidak boleh sebelum tanggal SPM ('.$spm->tanggal_spm->format('d-m-Y').').');
        }
    }

    private function rupiah(string $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
