<?php

namespace App\Services\Penjadwalan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Penjadwalan\JadwalUnit;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Perpanjangan batas waktu jadwal untuk unit tertentu (alasan wajib). */
class JadwalUnitService extends MasterDataService
{
    protected function model(): string
    {
        return JadwalUnit::class;
    }

    public function kolomCari(): array
    {
        return ['unit.kode_unit', 'unit.nama_unit', 'jadwal_unit.alasan'];
    }

    public function urutDefault(): ?string
    {
        return 'jadwal_unit.waktu_selesai_override';
    }

    public function query(array $filter = []): Builder
    {
        return JadwalUnit::query()
            ->select('jadwal_unit.*')
            ->join('jadwal', 'jadwal.id', '=', 'jadwal_unit.id_jadwal')
            ->join('unit', 'unit.id', '=', 'jadwal_unit.id_unit')
            ->with(['jadwal', 'unit'])
            ->where('jadwal.tahun_anggaran', $this->tahun())
            ->whereNull('jadwal.deleted_at')
            ->when($filter['jadwal'] ?? null, fn ($q, $v) => $q->where('jadwal_unit.id_jadwal', $v));
    }

    public function label(Model $model): string
    {
        return $model->unit->kode_unit.' – '.$model->jadwal->nama_jadwal;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $jadwal = Jadwal::query()->where('tahun_anggaran', $this->tahun())->find($data['id_jadwal'])
            ?? throw new AturanBisnisException('Jadwal tidak ditemukan pada TA aktif.');

        if (! in_array($jadwal->status, ['aktif', 'ditutup'], true)) {
            throw new AturanBisnisException('Perpanjangan hanya untuk jadwal berstatus aktif atau ditutup.');
        }

        if (! Unit::query()->whereKey($data['id_unit'])->where('tahun_anggaran', $jadwal->tahun_anggaran)->exists()) {
            throw new AturanBisnisException('Unit tidak ditemukan pada TA jadwal.');
        }

        if (Carbon::parse($data['waktu_selesai_override'])->lte($jadwal->waktu_selesai)) {
            throw new AturanBisnisException('Batas waktu perpanjangan harus setelah batas akhir jadwal ('.$jadwal->waktu_selesai->format('d-m-Y H:i').').');
        }

        $ganda = JadwalUnit::query()->where('id_jadwal', $jadwal->id)->where('id_unit', $data['id_unit'])
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))->exists();
        if ($ganda) {
            throw new AturanBisnisException('Unit ini sudah memiliki perpanjangan pada jadwal tersebut; ubah data yang ada.');
        }

        return $data;
    }
}
