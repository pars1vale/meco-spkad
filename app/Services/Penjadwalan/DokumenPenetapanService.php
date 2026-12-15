<?php

namespace App\Services\Penjadwalan;

use App\Exceptions\AturanBisnisException;
use App\Models\Penjadwalan\DokumenPenetapan;
use App\Models\Penjadwalan\Jadwal;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Dokumen penetapan anggaran (Perda APBD, Perkada penjabaran, dan perubahannya) per jadwal.
 * Berkas PDF disimpan privat di disk 'local' (storage/app/dokumen-penetapan/<tahun>/), diunduh lewat route berizin.
 */
class DokumenPenetapanService extends MasterDataService
{
    public const JENIS = [
        'perda_apbd' => 'Perda APBD',
        'perkada_penjabaran' => 'Perkada Penjabaran APBD',
        'perda_perubahan' => 'Perda Perubahan APBD',
        'perkada_perubahan' => 'Perkada Penjabaran Perubahan APBD',
    ];

    private const DISK = 'local';

    protected function model(): string
    {
        return DokumenPenetapan::class;
    }

    public function kolomCari(): array
    {
        return ['dokumen_penetapan.nomor', 'jadwal.nama_jadwal'];
    }

    public function urutDefault(): ?string
    {
        return 'dokumen_penetapan.tanggal';
    }

    public function query(array $filter = []): Builder
    {
        return DokumenPenetapan::query()
            ->select('dokumen_penetapan.*')
            ->join('jadwal', 'jadwal.id', '=', 'dokumen_penetapan.id_jadwal')
            ->with('jadwal')
            ->where('jadwal.tahun_anggaran', $this->tahun())
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('dokumen_penetapan.jenis', $v));
    }

    public function label(Model $model): string
    {
        return self::JENIS[$model->jenis].' No. '.$model->nomor;
    }

    public function berkas(DokumenPenetapan $dokumen): array
    {
        if (! $dokumen->file_path || ! Storage::disk(self::DISK)->exists($dokumen->file_path)) {
            throw new AturanBisnisException('Berkas dokumen tidak tersedia.');
        }

        return [Storage::disk(self::DISK)->path($dokumen->file_path), $this->namaUnduh($dokumen)];
    }

    protected function siapkan(array $data, Model $model): array
    {
        $jadwal = Jadwal::query()->where('tahun_anggaran', $this->tahun())->find($data['id_jadwal'])
            ?? throw new AturanBisnisException('Jadwal tidak ditemukan pada TA aktif.');

        if (! $model->exists && empty($data['berkas'])) {
            throw new AturanBisnisException('Berkas PDF wajib diunggah.');
        }

        if (($data['berkas'] ?? null) instanceof UploadedFile) {
            $lama = $model->file_path;
            $data['file_path'] = $data['berkas']->store("dokumen-penetapan/{$jadwal->tahun_anggaran}", self::DISK);
            // berkas lama dihapus setelah transaksi berhasil
            if ($lama) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($lama));
            }
        }

        return $data;
    }

    private function namaUnduh(DokumenPenetapan $dokumen): string
    {
        return str_replace(['/', '\\', ' '], ['-', '-', '_'], self::JENIS[$dokumen->jenis].'_'.$dokumen->nomor).'.pdf';
    }
}
