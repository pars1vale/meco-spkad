<?php

namespace App\Services\MasterData;

use App\Exceptions\AturanBisnisException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dasar service data master (referensi, standar harga, pengaturan sederhana).
 * Subkelas cukup menentukan model, filter daftar, dan aturan bisnis (siapkan(), cekHapus()).
 *
 * @template TModel of Model
 */
abstract class MasterDataService
{
    /** @return class-string<TModel> */
    abstract protected function model(): string;

    /** @return array<int, string> kolom SQL untuk pencarian teks (DataTables & pilihan select) */
    abstract public function kolomCari(): array;

    /** Query daftar; $filter berasal dari filter di atas tabel / parameter pilihan select. */
    public function query(array $filter = []): Builder
    {
        return $this->model()::query();
    }

    public function tabel(): string
    {
        return (new ($this->model()))->getTable();
    }

    /** Teks satu baris pada pilihan select. */
    public function label(Model $model): string
    {
        return (string) $model->getKey();
    }

    /** Kolom urut default daftar & pilihan. */
    public function urutDefault(): ?string
    {
        return null;
    }

    /** @return TModel */
    public function cari(int|string $id): Model
    {
        return $this->model()::query()->findOrFail($id);
    }

    /**
     * Buat ($model null) atau perbarui. $data sudah tervalidasi FormRequest.
     *
     * @return TModel
     */
    public function simpan(array $data, ?Model $model = null): Model
    {
        return DB::transaction(function () use ($data, $model) {
            $model ??= new ($this->model());
            $data = $this->siapkan($data, $model);
            // hanya kolom $fillable; data lain (mis. daftar rekening) diproses di setelahSimpan()
            $model->fill(array_intersect_key($data, array_flip($model->getFillable())))->save();
            $this->setelahSimpan($model, $data);

            return $model;
        });
    }

    public function hapus(Model $model): void
    {
        DB::transaction(fn () => $this->hapusSatu($model));
    }

    /** Semua atau tidak sama sekali: bila satu gagal, tidak ada yang terhapus. */
    public function hapusBanyak(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            $models = $this->queryHapus()->whereKey($ids)->get();
            $models->each(fn (Model $m) => $this->hapusSatu($m));

            return $models->count();
        });
    }

    /**
     * Baris yang boleh dihapus lewat hapus banyak. Default: semua baris tabel; service yang membatasi
     * cari() per TA / cakupan unit meng-override ini dengan query() agar id di luar cakupan diabaikan.
     */
    protected function queryHapus(): Builder
    {
        return $this->model()::query();
    }

    /** @return Collection<int, array{id: mixed, text: string}> */
    public function opsi(string $kata = '', array $filter = [], int $batas = 30): Collection
    {
        $query = $this->query($filter);

        if ($kata !== '') {
            $query->where(function (Builder $q) use ($kata) {
                foreach ($this->kolomCari() as $k) {
                    $q->orWhere($k, 'like', '%'.addcslashes($kata, '%_\\').'%');
                }
            });
        }

        if ($urut = $this->urutDefault()) {
            $query->orderBy($urut);
        }

        return $query->limit($batas)->get()->map(fn (Model $m) => ['id' => $m->getKey(), 'text' => $this->label($m)]);
    }

    /** Tahun anggaran aktif (dipilih saat login). */
    protected function tahun(): int
    {
        return (int) session('tahun_anggaran', now()->year);
    }

    /** Ubah/lengkapi data sebelum disimpan; lempar AturanBisnisException bila melanggar aturan. */
    protected function siapkan(array $data, Model $model): array
    {
        return $data;
    }

    protected function setelahSimpan(Model $model, array $data): void {}

    /** Aturan tambahan sebelum hapus (FK sudah dijaga database). */
    protected function cekHapus(Model $model): void {}

    private function hapusSatu(Model $model): void
    {
        $this->cekHapus($model);

        try {
            $model->delete();
        } catch (QueryException $e) {
            // 1451: baris masih dirujuk foreign key
            if (($e->errorInfo[1] ?? null) === 1451) {
                throw new AturanBisnisException(sprintf('"%s" tidak dapat dihapus karena masih dipakai oleh data lain.', $this->label($model)));
            }
            throw $e;
        }
    }
}
