<?php

namespace App\Services\StandarHarga;

use App\Exceptions\AturanBisnisException;
use App\Models\Referensi\Akun;
use App\Models\StandarHarga\KelompokStandarHarga;
use App\Models\StandarHarga\StandarHarga;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Standar harga (SSH/HSPK/ASB/SBU) per tahun anggaran beserta rekening belanja yang boleh memakainya.
 *
 * Aturan:
 *  - kode diawali kode kelompok + '.'; bila dikosongkan dibuat otomatis: <kode kelompok>.<urut 5 digit>
 *  - kode unik per tahun anggaran
 *  - rekening belanja: akun belanja level 6 pada TA yang sama (dipakai RKA: pasangan standar harga–akun
 *    harus terdaftar di sini)
 */
class StandarHargaService extends MasterDataService
{
    public const TIPE = ['SSH' => 'SSH', 'HSPK' => 'HSPK', 'ASB' => 'ASB', 'SBU' => 'SBU'];

    protected function model(): string
    {
        return StandarHarga::class;
    }

    public function kolomCari(): array
    {
        return ['standar_harga.kode_standar_harga', 'standar_harga.nama_standar_harga', 'standar_harga.spesifikasi'];
    }

    public function urutDefault(): ?string
    {
        return 'standar_harga.kode_standar_harga';
    }

    public function query(array $filter = []): Builder
    {
        return StandarHarga::query()
            ->with(['satuan', 'kelompokStandarHarga'])
            ->withCount('akunBelanja')
            ->where('standar_harga.tahun_anggaran', $this->tahun())
            ->when($filter['tipe'] ?? null, fn ($q, $v) => $q->where('tipe_standar_harga', $v))
            ->when($filter['kelompok'] ?? null, fn ($q, $v) => $q->where('id_kel_standar_harga', $v))
            ->when($filter['akun'] ?? null, fn ($q, $v) => $q->whereHas('akunBelanja', fn ($q) => $q->whereKey($v)))
            ->when(isset($filter['active']) && $filter['active'] !== '', fn ($q) => $q->where('standar_harga.active', (bool) $filter['active']));
    }

    public function label(Model $model): string
    {
        return $model->kode_standar_harga.' – '.$model->nama_standar_harga;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $tahun = $data['tahun_anggaran'] = $model->exists ? $model->tahun_anggaran : $this->tahun();
        $kelompok = KelompokStandarHarga::query()->findOrFail($data['id_kel_standar_harga']);
        $kode = trim((string) ($data['kode_standar_harga'] ?? ''));

        if ($kode === '') {
            $kode = $this->kodeBerikutnya($kelompok, $tahun);
        } elseif (! str_starts_with($kode, $kelompok->kode_kel_standar_harga.'.')) {
            throw new AturanBisnisException("Kode harus diawali kode kelompok \"{$kelompok->kode_kel_standar_harga}.\".");
        }

        $dipakai = StandarHarga::query()->where('tahun_anggaran', $tahun)->where('kode_standar_harga', $kode)
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))->exists();
        if ($dipakai) {
            throw new AturanBisnisException("Kode standar harga \"$kode\" sudah ada pada TA $tahun.");
        }

        $rekening = array_values(array_unique(array_map('intval', $data['rekening'] ?? [])));
        $sah = Akun::query()->whereKey($rekening)->where('tahun_anggaran', $tahun)
            ->where('jenis_akun', 'belanja')->where('level', 6)->count();
        if ($sah !== count($rekening)) {
            throw new AturanBisnisException("Rekening belanja harus akun belanja level 6 (sub rincian objek) TA $tahun.");
        }

        $data['kode_standar_harga'] = $kode;
        $data['rekening'] = $rekening;

        return $data;
    }

    protected function setelahSimpan(Model $model, array $data): void
    {
        $model->akunBelanja()->sync($data['rekening']);
    }

    /** <kode kelompok>.<urut 5 digit> berikutnya pada TA. Dipanggil di dalam transaksi simpan(). */
    private function kodeBerikutnya(KelompokStandarHarga $kelompok, int $tahun): string
    {
        $awalan = $kelompok->kode_kel_standar_harga.'.';
        $terakhir = StandarHarga::query()
            ->where('tahun_anggaran', $tahun)
            ->where('kode_standar_harga', 'like', addcslashes($awalan, '%_\\').'%')
            ->lockForUpdate()
            ->pluck('kode_standar_harga')
            ->map(fn ($k) => substr($k, strlen($awalan)))
            ->filter(fn ($s) => ctype_digit($s))
            ->map(fn ($s) => (int) $s)
            ->max() ?? 0;

        return $awalan.str_pad((string) ($terakhir + 1), 5, '0', STR_PAD_LEFT);
    }
}
