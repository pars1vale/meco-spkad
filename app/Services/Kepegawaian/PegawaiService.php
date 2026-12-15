<?php

namespace App\Services\Kepegawaian;

use App\Exceptions\AturanBisnisException;
use App\Models\Kepegawaian\Pegawai;
use App\Models\Kepegawaian\PegawaiProfil;
use App\Models\Organisasi\Unit;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Pegawai = profil (identitas lintas tahun, NIK/NPWP terenkripsi) + penempatan per TA (unit, jabatan, atasan).
 * Satu baris daftar = satu penempatan pada TA aktif; satu profil hanya punya satu penempatan per TA.
 *
 * Tambah dengan NIP yang sudah ada memakai profil tersebut (mis. pegawai tahun lalu ditempatkan lagi).
 */
class PegawaiService extends MasterDataService
{
    public const STATUS = ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'];

    /** Field form milik pegawai_profil (sisanya milik pegawai). */
    public const FIELD_PROFIL = ['nip', 'nama', 'nik', 'npwp', 'id_pangkat_golongan', 'tanggal_lahir', 'alamat'];

    protected function model(): string
    {
        return Pegawai::class;
    }

    public function kolomCari(): array
    {
        return ['pegawai_profil.nip', 'pegawai_profil.nama', 'unit.nama_unit', 'unit.kode_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'pegawai_profil.nama';
    }

    public function query(array $filter = []): Builder
    {
        return Pegawai::query()
            ->select('pegawai.*')
            ->join('pegawai_profil', 'pegawai_profil.id', '=', 'pegawai.id_pegawai_profil')
            ->join('unit', 'unit.id', '=', 'pegawai.id_unit')
            ->with(['pegawaiProfil.pangkatGolongan', 'unit', 'jabatan', 'atasan.pegawaiProfil'])
            ->where('pegawai.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            // unit: unit itu sendiri + sub unitnya
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('pegawai.id_unit', $v)->orWhere('unit.id_induk', $v)))
            // satu_skpd: semua pegawai dalam SKPD yang sama dengan unit ini (SKPD induk + seluruh sub unitnya)
            ->when($filter['satu_skpd'] ?? null, function ($q, $v) {
                $akar = Unit::query()->whereKey($v)->value(DB::raw('COALESCE(id_induk, id)'));
                $q->where(fn ($w) => $w->where('unit.id', $akar)->orWhere('unit.id_induk', $akar));
            })
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('pegawai.status', $v))
            ->when($filter['kecuali'] ?? null, fn ($q, $v) => $q->where('pegawai.id', '!=', $v));
    }

    protected function queryHapus(): Builder
    {
        return $this->query();
    }

    public function cari(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function label(Model $model): string
    {
        $p = $model->pegawaiProfil;

        return $p->nama.($p->nip ? ' ('.$p->nip.')' : '');
    }

    /** NIK/NPWP untuk tampilan: 4 digit awal & akhir. */
    public static function samarkan(?string $nilai): string
    {
        if ($nilai === null || $nilai === '') {
            return '-';
        }

        return strlen($nilai) <= 8 ? str_repeat('•', strlen($nilai)) : substr($nilai, 0, 4).str_repeat('•', strlen($nilai) - 8).substr($nilai, -4);
    }

    /**
     * Dijalankan di dalam transaksi simpan(): profil ditulis di sini, lalu kolom penempatan dikembalikan
     * untuk diisi ke baris pegawai.
     */
    protected function siapkan(array $data, Model $model): array
    {
        $tahun = $model->exists ? $model->tahun_anggaran : $this->tahun();

        $unit = Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->find($data['id_unit'])
            ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');

        $profil = $this->profil($data, $model, $tahun);

        if (! empty($data['id_atasan'])) {
            $this->cekAtasan((int) $data['id_atasan'], $model, $tahun);
        }

        $profil->fill(array_intersect_key($data, array_flip(self::FIELD_PROFIL)))->save();

        return [
            'id_pegawai_profil' => $profil->id,
            'id_unit' => $unit->id,
            'id_jabatan' => $data['id_jabatan'] ?? null,
            'id_atasan' => $data['id_atasan'] ?? null,
            'tahun_anggaran' => $tahun,
            'status' => $data['status'],
        ];
    }

    protected function cekHapus(Model $model): void
    {
        if ($model->bawahan()->exists()) {
            throw new AturanBisnisException("\"{$this->label($model)}\" masih menjadi atasan pegawai lain.");
        }
    }

    public function hapus(Model $model): void
    {
        parent::hapus($model);
        $this->hapusProfilYatim($model->id_pegawai_profil);
    }

    public function hapusBanyak(array $ids): int
    {
        $profil = Pegawai::query()->whereKey($ids)->pluck('id_pegawai_profil');
        $jumlah = parent::hapusBanyak($ids);
        $profil->unique()->each(fn ($id) => $this->hapusProfilYatim($id));

        return $jumlah;
    }

    /** Profil tanpa penempatan dan tanpa akun ikut dihapus; bila masih dirujuk data lain, dibiarkan. */
    private function hapusProfilYatim(int $idProfil): void
    {
        $profil = PegawaiProfil::query()->find($idProfil);

        if ($profil && ! $profil->pegawai()->exists() && ! $profil->user()->exists()) {
            try {
                $profil->delete();
            } catch (\Illuminate\Database\QueryException) {
                // masih dirujuk (mis. pihak ketiga): profil tetap disimpan
            }
        }
    }

    /** Profil yang dipakai: milik penempatan ini (ubah), profil ber-NIP sama (tambah), atau profil baru. */
    private function profil(array $data, Model $model, int $tahun): PegawaiProfil
    {
        $nip = $data['nip'] ?? null;
        $lain = $nip === null ? null : PegawaiProfil::query()->where('nip', $nip)
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->id_pegawai_profil))->first();

        if ($model->exists) {
            if ($lain) {
                throw new AturanBisnisException("NIP $nip sudah dipakai pegawai lain ({$lain->nama}).");
            }

            return $model->pegawaiProfil;
        }

        if ($lain) {
            $sudah = Pegawai::query()->with('unit')->where('id_pegawai_profil', $lain->id)->where('tahun_anggaran', $tahun)->first();
            if ($sudah) {
                throw new AturanBisnisException("Pegawai dengan NIP $nip sudah ditempatkan pada TA $tahun di {$sudah->unit->nama_unit}; ubah data penempatan tersebut.");
            }

            return $lain;
        }

        return new PegawaiProfil;
    }

    private function cekAtasan(int $idAtasan, Model $model, int $tahun): void
    {
        $atasan = Pegawai::query()->where('tahun_anggaran', $tahun)->find($idAtasan)
            ?? throw new AturanBisnisException('Atasan tidak ditemukan pada TA yang sama.');

        // telusuri rantai atasan: tidak boleh kembali ke pegawai ini
        for ($p = $atasan, $i = 0; $p !== null && $i < 50; $p = $p->atasan, $i++) {
            if ($model->exists && $p->is($model)) {
                throw new AturanBisnisException('Atasan tidak valid: pegawai tidak dapat menjadi atasan dirinya sendiri (langsung maupun berantai).');
            }
        }
    }
}
