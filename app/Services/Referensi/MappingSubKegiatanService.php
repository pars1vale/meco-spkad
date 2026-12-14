<?php

namespace App\Services\Referensi;

use App\Exceptions\AturanBisnisException;
use App\Services\MasterData\MasterDataService;
use App\Services\Referensi\Nomenklatur\SubKegiatanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Pemetaan label (SPM / kemiskinan) ke sub kegiatan pada TA aktif. Satu pasangan label–sub kegiatan per tahun.
 * Sub kegiatan harus berlaku pada TA tersebut; label harus milik TA yang sama.
 */
abstract class MappingSubKegiatanService extends MasterDataService
{
    /** Kolom FK label, mis. 'id_spm_label' */
    abstract public function kolomLabel(): string;

    /** Nama relasi label pada model mapping */
    abstract public function relasiLabel(): string;

    /** @return class-string<MasterDataService> */
    abstract public function serviceLabel(): string;

    public function kolomCari(): array
    {
        return ['sub_kegiatan.kode_lengkap', 'sub_kegiatan.nama_sub_kegiatan'];
    }

    public function urutDefault(): ?string
    {
        return 'sub_kegiatan.kode_lengkap';
    }

    public function query(array $filter = []): Builder
    {
        $tabel = $this->tabel();

        return $this->model()::query()
            ->select("$tabel.*")
            ->join('sub_kegiatan', 'sub_kegiatan.id', '=', "$tabel.id_sub_kegiatan")
            ->with([$this->relasiLabel(), 'subKegiatan'])
            ->where("$tabel.tahun_anggaran", $this->tahun())
            ->when($filter['label'] ?? null, fn ($q, $v) => $q->where("$tabel.{$this->kolomLabel()}", $v));
    }

    public function label(Model $model): string
    {
        return $model->subKegiatan->kode_lengkap.' ↔ '.app($this->serviceLabel())->label($model->getRelationValue($this->relasiLabel()));
    }

    protected function siapkan(array $data, Model $model): array
    {
        $tahun = $data['tahun_anggaran'] = $model->exists ? $model->tahun_anggaran : $this->tahun();

        $label = app($this->serviceLabel())->query()->find($data[$this->kolomLabel()]);
        if (! $label) {
            throw new AturanBisnisException("Label tidak ditemukan pada TA $tahun.");
        }

        if (! app(SubKegiatanService::class)->query()->whereKey($data['id_sub_kegiatan'])->exists()) {
            throw new AturanBisnisException("Sub kegiatan tidak berlaku pada TA $tahun.");
        }

        $ganda = $this->model()::query()
            ->where($this->kolomLabel(), $data[$this->kolomLabel()])
            ->where('id_sub_kegiatan', $data['id_sub_kegiatan'])
            ->where('tahun_anggaran', $tahun)
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))
            ->exists();
        if ($ganda) {
            throw new AturanBisnisException('Pemetaan label dan sub kegiatan ini sudah ada.');
        }

        return $data;
    }
}
