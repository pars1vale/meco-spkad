<?php

namespace App\Services\Referensi;

use App\Exceptions\AturanBisnisException;
use App\Models\Referensi\Akun;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Bagan akun (rekening) per tahun anggaran, 6 tingkat: 5 > 5.1 > 5.1.02 > 5.1.02.01 > 5.1.02.01.01 > 5.1.02.01.01.0001.
 * Level & jenis akun diturunkan dari induk; kode anak wajib diawali kode induk + '.'.
 */
class AkunService extends MasterDataService
{
    public const JENIS = ['4' => 'pendapatan', '5' => 'belanja', '6' => 'pembiayaan'];

    public const FLAG = [
        'is_gaji_asn' => 'Gaji ASN', 'is_barjas' => 'Barang & jasa', 'is_modal_tanah' => 'Modal tanah', 'is_bunga' => 'Bunga',
        'is_subsidi' => 'Subsidi', 'is_hibah_uang' => 'Hibah uang', 'is_hibah_barang' => 'Hibah barang', 'is_sosial_uang' => 'Bansos uang',
        'is_sosial_barang' => 'Bansos barang', 'is_bagi_hasil' => 'Bagi hasil', 'is_bankeu_umum' => 'Bankeu umum',
        'is_bankeu_khusus' => 'Bankeu khusus', 'is_btt' => 'BTT', 'is_bos' => 'BOS',
    ];

    protected function model(): string
    {
        return Akun::class;
    }

    public function kolomCari(): array
    {
        return ['akun.kode_akun', 'akun.nama_akun'];
    }

    public function urutDefault(): ?string
    {
        return 'akun.kode_akun';
    }

    public function query(array $filter = []): Builder
    {
        return Akun::query()
            ->where('akun.tahun_anggaran', $this->tahun())
            ->when($filter['jenis_akun'] ?? null, fn ($q, $v) => $v === 'lainnya' ? $q->whereNull('jenis_akun') : $q->where('jenis_akun', $v))
            ->when($filter['level'] ?? null, fn ($q, $v) => $q->where('level', $v))
            ->when($filter['level_maks'] ?? null, fn ($q, $v) => $q->where('level', '<=', $v))
            ->when(isset($filter['active']) && $filter['active'] !== '', fn ($q) => $q->where('akun.active', (bool) $filter['active']));
    }

    public function label(Model $model): string
    {
        return $model->kode_akun.' – '.$model->nama_akun;
    }

    protected function siapkan(array $data, Model $model): array
    {
        $data['tahun_anggaran'] = $model->exists ? $model->tahun_anggaran : $this->tahun();
        $kode = $data['kode_akun'] = trim($data['kode_akun']);

        if (! empty($data['id_induk'])) {
            $induk = Akun::query()->where('tahun_anggaran', $data['tahun_anggaran'])->findOrFail($data['id_induk']);

            if ($model->exists && $induk->id === $model->id) {
                throw new AturanBisnisException('Akun tidak dapat menjadi induk dirinya sendiri.');
            }
            if (! str_starts_with($kode, $induk->kode_akun.'.')) {
                throw new AturanBisnisException("Kode akun harus diawali kode induk \"{$induk->kode_akun}.\".");
            }
            if ($induk->level >= 6) {
                throw new AturanBisnisException('Akun level 6 (sub rincian objek) tidak dapat memiliki anak.');
            }

            $data['level'] = $induk->level + 1;
            $data['jenis_akun'] = $induk->jenis_akun;
        } else {
            if (str_contains($kode, '.')) {
                throw new AturanBisnisException('Akun tanpa induk hanya untuk level 1 (kode satu segmen, mis. 5). Pilih akun induk.');
            }
            $data['level'] = 1;
            $data['jenis_akun'] = self::JENIS[$kode] ?? null;
        }

        if ($model->exists && $model->level !== $data['level'] && $model->anak()->exists()) {
            throw new AturanBisnisException('Level akun yang sudah memiliki anak tidak dapat diubah.');
        }

        $dipakai = Akun::query()->where('tahun_anggaran', $data['tahun_anggaran'])->where('kode_akun', $kode)
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))->exists();
        if ($dipakai) {
            throw new AturanBisnisException("Kode akun \"$kode\" sudah ada pada TA {$data['tahun_anggaran']}.");
        }

        return $data;
    }
}
