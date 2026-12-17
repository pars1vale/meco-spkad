<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penatausahaan\BesaranUp;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 11b: besaran uang persediaan (UP) & bagian UP lewat KKPD per unit per TA (batas SPP UP di langkah 12b).
 *
 * Aturan:
 *  - satu baris per unit per TA; unit pada TA aktif dalam cakupan akses; unit terkunci setelah dibuat;
 *  - besaran UP > 0; UP-KKPD ≥ 0 dan ≤ besaran UP (KKPD adalah bagian dari UP);
 *  - bila unit sudah ber-SPP UP (bukan dibatalkan): besaran UP tidak boleh di bawah Σ SPP UP tersebut, dan baris
 *    tidak dapat dihapus.
 */
class BesaranUpService extends MasterDataService
{
    protected function model(): string
    {
        return BesaranUp::class;
    }

    public function kolomCari(): array
    {
        return ['unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'unit.kode_unit';
    }

    public function query(array $filter = []): Builder
    {
        return BesaranUp::query()->select('besaran_up.*')
            ->join('unit', 'unit.id', '=', 'besaran_up.id_unit')
            ->where('besaran_up.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with('unit')
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('besaran_up.id_unit', $v));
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
        return 'UP '.$model->unit->nama_unit;
    }

    protected function siapkan(array $data, Model $model): array
    {
        /** @var BesaranUp $model */
        $data['besaran_up_kkpd'] = $data['besaran_up_kkpd'] ?? 0;

        if ($model->exists) {
            $data['id_unit'] = $model->id_unit;
            $data['tahun_anggaran'] = $model->tahun_anggaran;
        } else {
            Unit::query()->where('tahun_anggaran', $this->tahun())->aksesUnit()->find($data['id_unit'] ?? 0)
                ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
            $data['tahun_anggaran'] = $this->tahun();
            if (BesaranUp::query()->where('tahun_anggaran', $data['tahun_anggaran'])->where('id_unit', $data['id_unit'])->exists()) {
                throw new AturanBisnisException('Besaran UP unit ini pada TA '.$data['tahun_anggaran'].' sudah ada; ubah baris yang ada.');
            }
        }

        if (bccomp((string) $data['besaran_up_kkpd'], (string) $data['besaran_up'], 2) > 0) {
            throw new AturanBisnisException('Besaran UP-KKPD tidak boleh melebihi besaran UP (KKPD adalah bagian dari UP).');
        }

        $terpakai = $this->sppUp((int) $data['id_unit'], (int) $data['tahun_anggaran']);
        if (bccomp((string) $data['besaran_up'], $terpakai, 2) < 0) {
            throw new AturanBisnisException('Besaran UP tidak boleh di bawah SPP UP yang sudah diajukan (Rp '.number_format((float) $terpakai, 2, ',', '.').').');
        }

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        if (bccomp($this->sppUp((int) $model->id_unit, (int) $model->tahun_anggaran), '0', 2) > 0) {
            throw new AturanBisnisException("Besaran UP {$model->unit->nama_unit} tidak dapat dihapus karena sudah ada SPP UP.");
        }
    }

    /** Besaran UP unit pada TA (dipakai SPP UP). */
    public function untuk(int $idUnit, int $tahun): ?BesaranUp
    {
        return BesaranUp::query()->where('tahun_anggaran', $tahun)->where('id_unit', $idUnit)->first();
    }

    /** Σ SPP UP unit pada TA yang tidak dibatalkan. */
    private function sppUp(int $idUnit, int $tahun): string
    {
        return (string) (DB::table('spp')->where('id_unit', $idUnit)->where('tahun_anggaran', $tahun)->where('jenis', 'UP')
            ->where('status', '!=', 'dibatalkan')->whereNull('deleted_at')->sum('nilai_spp') ?: '0');
    }
}
