<?php

namespace App\Services\Referensi\Nomenklatur;

use App\Exceptions\AturanBisnisException;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nomenklatur urusan > bidang urusan > program > kegiatan > sub kegiatan (Kepmendagri 900/050).
 *
 * Aturan:
 *  - kode anak diawali kode induk + '.' (sub kegiatan: kode_lengkap = kode kegiatan + '.' + kode_sub_kegiatan)
 *  - kode tidak boleh dipakai baris lain yang masa berlakunya beririsan
 *  - masa berlaku anak harus berada di dalam masa berlaku induk
 *  - daftar & pilihan default hanya yang berlaku pada TA aktif (filter berlaku=semua untuk semuanya)
 */
abstract class NomenklaturService extends MasterDataService
{
    /**
     * @return array{kode: string, nama: string, kode_lengkap?: string,
     *   induk?: array{fk: string, relasi: string, model: class-string<Model>, kode: string, label: string}}
     */
    abstract public function definisi(): array;

    public function kolomCari(): array
    {
        $d = $this->definisi();
        $tabel = $this->tabel();

        return [$tabel.'.'.($d['kode_lengkap'] ?? $d['kode']), $tabel.'.'.$d['nama']];
    }

    public function urutDefault(): ?string
    {
        $d = $this->definisi();

        return $this->tabel().'.'.($d['kode_lengkap'] ?? $d['kode']);
    }

    public function query(array $filter = []): Builder
    {
        $d = $this->definisi();
        $tabel = $this->tabel();
        $query = parent::query()->select("$tabel.*");

        if (isset($d['induk'])) {
            $query->with($d['induk']['relasi']);
            if (! empty($filter['induk'])) {
                $query->where("$tabel.{$d['induk']['fk']}", $filter['induk']);
            }
        }

        if (($filter['berlaku'] ?? 'tahun') !== 'semua') {
            $this->scopeBerlaku($query, $this->tahun());
        }

        if (isset($filter['active']) && $filter['active'] !== '') {
            $query->where("$tabel.active", (bool) $filter['active']);
        }

        return $query;
    }

    public function label(Model $model): string
    {
        $d = $this->definisi();

        return $model->getAttribute($d['kode_lengkap'] ?? $d['kode']).' – '.$model->getAttribute($d['nama']);
    }

    protected function siapkan(array $data, Model $model): array
    {
        $d = $this->definisi();
        $dari = (int) $data['berlaku_dari'];
        $sampai = isset($data['berlaku_sampai']) ? (int) $data['berlaku_sampai'] : null;

        if ($sampai !== null && $sampai < $dari) {
            throw new AturanBisnisException('Tahun "berlaku sampai" tidak boleh sebelum "berlaku dari".');
        }

        $kode = trim($data[$d['kode']]);
        $kodeUnik = $kode;

        if (isset($d['induk'])) {
            $induk = $d['induk']['model']::query()->findOrFail($data[$d['induk']['fk']]);
            $kodeInduk = $induk->getAttribute($d['induk']['kode']);

            if (isset($d['kode_lengkap'])) {
                $kodeUnik = $data[$d['kode_lengkap']] = $kodeInduk.'.'.$kode;
            } elseif (! str_starts_with($kode, $kodeInduk.'.')) {
                throw new AturanBisnisException(sprintf('Kode harus diawali kode %s "%s.".', strtolower($d['induk']['label']), $kodeInduk));
            }

            if ($dari < $induk->berlaku_dari || ($induk->berlaku_sampai !== null && ($sampai === null || $sampai > $induk->berlaku_sampai))) {
                throw new AturanBisnisException(sprintf(
                    'Masa berlaku harus di dalam masa berlaku %s (%d–%s).',
                    strtolower($d['induk']['label']),
                    $induk->berlaku_dari,
                    $induk->berlaku_sampai ?? 'sekarang',
                ));
            }
        }

        $kolomUnik = $d['kode_lengkap'] ?? $d['kode'];
        $bentrok = $this->model()::query()
            ->where($kolomUnik, $kodeUnik)
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))
            ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>=', $dari))
            ->when($sampai !== null, fn ($q) => $q->where('berlaku_dari', '<=', $sampai))
            ->exists();

        if ($bentrok) {
            throw new AturanBisnisException("Kode \"$kodeUnik\" sudah dipakai pada masa berlaku yang beririsan.");
        }

        $data[$d['kode']] = $kode;

        return $data;
    }

    private function scopeBerlaku(Builder $query, int $tahun): void
    {
        $tabel = $this->tabel();
        $query->where("$tabel.berlaku_dari", '<=', $tahun)
            ->where(fn ($q) => $q->whereNull("$tabel.berlaku_sampai")->orWhere("$tabel.berlaku_sampai", '>=', $tahun));
    }
}
