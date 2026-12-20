<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Penatausahaan\PenerimaanPembiayaan;
use App\Models\Penatausahaan\Rkud;
use App\Models\User;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Langkah 12h2: PB01 Penerimaan Pembiayaan (akun 6.1, termasuk SiLPA) — Permendagri 77/2020, keputusan 21-12-2026.
 *
 * Satu dokumen = satu rekening penerimaan pembiayaan dari DPA pembiayaan sah pada jadwal DPA aktif (unit pemilik DPA,
 * dalam cakupan). Isian: tanggal dana masuk RKUD (dalam TA, ≤ hari ini), RKUD penerima, no. referensi bank, nilai > 0
 * (tidak dibatasi anggaran, seperti pendapatan), uraian, dokumen dasar wajib (jenis, nomor, tanggal ≤ hari ini).
 *
 * Alur (config/dokumen_workflow.php): draft → ajukan (Kuasa BUD; nomor F17; no. referensi bank wajib) → sahkan (BUD,
 * pisah tugas) = realisasi | tolak beralasan → perbaiki & ajukan ulang; batal beralasan (BUD) dari draft/ditolak/disahkan.
 * Ajukan & sahkan memeriksa ulang seluruh aturan. Hapus hanya draft tanpa nomor.
 */
class PenerimaanPembiayaanService extends MasterDataService
{
    public const STATUS = ['draft' => 'Draft', 'diajukan' => 'Diajukan', 'disahkan' => 'Disahkan', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'];

    public const AKSI = ['ajukan', 'sahkan', 'tolak', 'batal'];

    /** Saran jenis dokumen dasar (isian tetap teks bebas). */
    public const DASAR = ['Perda APBD', 'Perda Pertanggungjawaban APBD', 'LHP BPK', 'Perda Dana Cadangan', 'Perjanjian Pinjaman', 'Keputusan Kepala Daerah', 'Lainnya'];

    public const AKUN_PENERIMAAN = '6.1';

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly SisaPaguService $sisaPagu,
        private readonly RealisasiPembiayaanService $realisasi,
    ) {}

    protected function model(): string
    {
        return PenerimaanPembiayaan::class;
    }

    public function kolomCari(): array
    {
        return ['penerimaan_pembiayaan.nomor', 'penerimaan_pembiayaan.uraian', 'penerimaan_pembiayaan.dasar_nomor', 'akun.kode_akun', 'akun.nama_akun'];
    }

    public function urutDefault(): ?string
    {
        return 'penerimaan_pembiayaan.id';
    }

    public function query(array $filter = []): Builder
    {
        return PenerimaanPembiayaan::query()->select('penerimaan_pembiayaan.*')
            ->join('unit', 'unit.id', '=', 'penerimaan_pembiayaan.id_unit')
            ->join('akun', 'akun.id', '=', 'penerimaan_pembiayaan.id_akun')
            ->where('penerimaan_pembiayaan.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with(['unit', 'akun', 'rkud'])
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('penerimaan_pembiayaan.status', $v))
            ->when($filter['bulan'] ?? null, fn ($q, $v) => $q->whereMonth('penerimaan_pembiayaan.tanggal', $v))
            ->when($filter['akun'] ?? null, fn ($q, $v) => $q->where('penerimaan_pembiayaan.id_akun', $v));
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
        return ($model->nomor ?: 'Draft #'.$model->id).' – '.$model->akun->kode_akun.' '.$model->akun->nama_akun;
    }

    /**
     * Pilihan rekening penerimaan pembiayaan (6.1) DPA pembiayaan sah pada jadwal DPA aktif dalam cakupan user.
     *
     * @return Collection<int, string> id_dpa_rincian => label
     */
    public function opsiRekening(?User $user = null): Collection
    {
        return $this->rekening($user)->mapWithKeys(fn ($r) => [$r['id_dpa_rincian'] => $r['kode_akun'].' '.$r['nama_akun'].' – '.$r['nama_unit']
            .' (anggaran Rp '.$this->rupiah($r['anggaran']).', terealisasi Rp '.$this->rupiah($r['realisasi']).')']);
    }

    /** @return Collection<int, string> */
    public function opsiRkud(): Collection
    {
        return Rkud::query()->with('bank')->orderBy('nama_rekening')->get()
            ->mapWithKeys(fn (Rkud $r) => [$r->id => $r->nama_rekening.' – '.$r->bank->nama_bank.' '.$r->nomor_rekening]);
    }

    // ------------------------------------------------------------------ simpan

    protected function siapkan(array $data, Model $model): array
    {
        /** @var PenerimaanPembiayaan $model */
        if ($model->exists) {
            $this->workflow->pastikanBolehDiubah($model);
            $data['tahun_anggaran'] = $model->tahun_anggaran;
        } else {
            $data['tahun_anggaran'] = $this->tahun();
        }
        $this->sisaPagu->jadwalDpaAktif((int) $data['tahun_anggaran'])
            ?? throw new AturanBisnisException('Belum ada jadwal DPA aktif pada TA ini. Penerimaan pembiayaan dicatat atas DPA pembiayaan aktif.');

        $r = $this->rekening()->firstWhere('id_dpa_rincian', (int) ($data['id_dpa_rincian'] ?? 0))
            ?? throw new AturanBisnisException('Rekening tidak termasuk penerimaan pembiayaan (6.1) DPA pembiayaan sah pada jadwal DPA aktif dalam cakupan Anda.');
        $data['id_unit'] = $r['id_unit'];
        $data['id_akun'] = $r['id_akun'];

        $this->cekTanggal((int) $data['tahun_anggaran'], (string) $data['tanggal']);
        if ((string) $data['dasar_tanggal'] > now()->toDateString()) {
            throw new AturanBisnisException('Tanggal dokumen dasar tidak boleh setelah hari ini.');
        }
        Rkud::query()->whereKey($data['id_rkud'] ?? 0)->exists() || throw new AturanBisnisException('RKUD penerima tidak ditemukan.');
        foreach (['uraian', 'dasar_jenis', 'dasar_nomor', 'no_ref_bank'] as $k) {
            $data[$k] = filled($data[$k] ?? null) ? trim((string) $data[$k]) : null;
        }
        $data['nilai'] = bcadd((string) $data['nilai'], '0', 2);

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        if ($model->status !== 'draft' || filled($model->nomor)) {
            throw new AturanBisnisException('Hanya penerimaan pembiayaan draft yang belum bernomor yang dapat dihapus.');
        }
    }

    // ------------------------------------------------------------------ alur

    public function jalankan(PenerimaanPembiayaan $m, string $aksi, ?string $alasan = null): PenerimaanPembiayaan
    {
        in_array($aksi, self::AKSI, true) || abort(404);

        return $this->workflow->jalankan($m, $aksi, $alasan, function (PenerimaanPembiayaan $d) use ($aksi) {
            if (in_array($aksi, ['ajukan', 'sahkan'], true) && $masalah = $this->periksa($d)) {
                throw new AturanBisnisException('Penerimaan pembiayaan belum dapat '.($aksi === 'ajukan' ? 'diajukan' : 'disahkan').': '.$masalah[0]);
            }
        });
    }

    /** @return array<int, string> */
    public function aksiTersedia(PenerimaanPembiayaan $m): array
    {
        return array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($m)));
    }

    /** @return list<string> */
    public function periksa(PenerimaanPembiayaan $m): array
    {
        $masalah = [];
        $tahun = (int) $m->tahun_anggaran;
        if ($this->sisaPagu->jadwalDpaAktif($tahun) === null) {
            $masalah[] = 'Belum ada jadwal DPA aktif pada TA ini.';
        } elseif (! $this->realisasi->rekening(['tahun' => $tahun, 'unit' => [$m->id_unit], 'kelompok' => self::AKUN_PENERIMAAN])->has($m->id_unit.'-'.$m->id_akun)) {
            $masalah[] = 'Rekening tidak lagi terdapat pada DPA pembiayaan sah jadwal DPA aktif; pilih ulang rekening.';
        }
        try {
            $this->cekTanggal($tahun, $m->tanggal->toDateString());
        } catch (AturanBisnisException $e) {
            $masalah[] = $e->getMessage();
        }
        if (bccomp((string) $m->nilai, '0', 2) <= 0) {
            $masalah[] = 'Nilai harus lebih dari nol.';
        }
        if (blank($m->no_ref_bank)) {
            $masalah[] = 'No. referensi bank / nota kredit wajib diisi.';
        }
        if (blank($m->dasar_jenis) || blank($m->dasar_nomor) || $m->dasar_tanggal === null) {
            $masalah[] = 'Dokumen dasar (jenis, nomor, tanggal) wajib diisi.';
        }

        return $masalah;
    }

    // ------------------------------------------------------------------ bantuan

    /** @return Collection<string, array<string, mixed>> */
    private function rekening(?User $user = null): Collection
    {
        $user ??= auth()->user();
        $tahun = $this->tahun();

        return $this->realisasi->rekening(['tahun' => $tahun, 'kelompok' => self::AKUN_PENERIMAAN,
            'unit' => $user?->aksesSemuaUnit() ? null : ($user?->unitIdsAkses($tahun) ?? [])]);
    }

    private function cekTanggal(int $tahun, string $tanggal): void
    {
        if ((int) substr($tanggal, 0, 4) !== $tahun) {
            throw new AturanBisnisException("Tanggal penerimaan harus dalam TA $tahun.");
        }
        if ($tanggal > now()->toDateString()) {
            throw new AturanBisnisException('Tanggal penerimaan tidak boleh setelah hari ini (dana harus sudah masuk RKUD).');
        }
    }

    private function rupiah(string $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }
}
