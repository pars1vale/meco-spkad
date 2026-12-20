<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penatausahaan\RekeningSkpd;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 11b: rekening bendahara per unit per TA. Jenis **pengeluaran** = tujuan SP2D UP/GU/TU (dipilih di SPP
 * langkah 12b) dan asal STS pengembalian; jenis **penerimaan** (langkah 12g) = rekening bendahara penerimaan.
 *
 * Aturan:
 *  - unit pada TA aktif dalam cakupan akses user; unit terkunci setelah dibuat;
 *  - nomor rekening unik per TA (spasi dibuang);
 *  - satu rekening AKTIF per unit per jenis per TA (rekening lama dinonaktifkan dulu sebelum yang baru diaktifkan);
 *  - unit & jenis terkunci setelah dibuat;
 *  - rekening yang sudah dipakai SPP: bank, nomor & nama rekening tidak dapat diubah (riwayat SPP tetap benar),
 *    hanya status aktif; penghapusan ditolak foreign key;
 *  - salin dari TA sebelumnya: rekening aktif TA lalu disalin ke unit berkode sama pada TA aktif yang belum
 *    memiliki rekening.
 */
class RekeningSkpdService extends MasterDataService
{
    public const STATUS = ['1' => 'Aktif', '0' => 'Nonaktif'];

    public const JENIS = ['pengeluaran' => 'Bendahara Pengeluaran', 'penerimaan' => 'Bendahara Penerimaan'];

    protected function model(): string
    {
        return RekeningSkpd::class;
    }

    public function kolomCari(): array
    {
        return ['rekening_skpd.no_rekening', 'rekening_skpd.nama_rekening', 'unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'unit.kode_unit';
    }

    public function query(array $filter = []): Builder
    {
        return RekeningSkpd::query()->select('rekening_skpd.*')
            ->join('unit', 'unit.id', '=', 'rekening_skpd.id_unit')
            ->where('rekening_skpd.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with(['unit', 'bank'])
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('rekening_skpd.id_unit', $v))
            ->when(isset(self::JENIS[$filter['jenis'] ?? '']), fn ($q) => $q->where('rekening_skpd.jenis', $filter['jenis']))
            ->when(isset($filter['status']), fn ($q) => $q->where('rekening_skpd.is_active', (bool) $filter['status']));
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
        return $model->bank->nama_bank.' '.$model->no_rekening.' a.n. '.$model->nama_rekening;
    }

    protected function siapkan(array $data, Model $model): array
    {
        /** @var RekeningSkpd $model */
        $data['no_rekening'] = preg_replace('/\s+/', '', $data['no_rekening']);
        $data['nama_rekening'] = trim($data['nama_rekening']);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        if ($model->exists) {
            $data['id_unit'] = $model->id_unit; // unit & jenis terkunci setelah dibuat
            $data['jenis'] = $model->jenis;
            $data['tahun_anggaran'] = $model->tahun_anggaran;
            $berubah = (int) $data['id_bank'] !== (int) $model->id_bank || $data['no_rekening'] !== $model->no_rekening || $data['nama_rekening'] !== $model->nama_rekening;
            if ($berubah && $this->dipakaiSpp($model)) {
                throw new AturanBisnisException('Rekening ini sudah dipakai SPP: bank, nomor, dan nama rekening tidak dapat diubah. Nonaktifkan lalu tambahkan rekening baru.');
            }
        } else {
            Unit::query()->where('tahun_anggaran', $this->tahun())->aksesUnit()->find($data['id_unit'] ?? 0)
                ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
            $data['tahun_anggaran'] = $this->tahun();
            $data['jenis'] = isset(self::JENIS[$data['jenis'] ?? '']) ? $data['jenis'] : 'pengeluaran';
        }

        $kembar = RekeningSkpd::query()->where('tahun_anggaran', $data['tahun_anggaran'])->where('no_rekening', $data['no_rekening'])
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->id))->with('unit')->first();
        if ($kembar) {
            throw new AturanBisnisException("Nomor rekening {$data['no_rekening']} sudah terdaftar untuk {$kembar->unit->nama_unit} pada TA {$data['tahun_anggaran']}.");
        }

        if ($data['is_active']) {
            $aktif = RekeningSkpd::query()->where('tahun_anggaran', $data['tahun_anggaran'])->where('id_unit', $data['id_unit'])->where('jenis', $data['jenis'])
                ->where('is_active', true)->when($model->exists, fn ($q) => $q->whereKeyNot($model->id))->first();
            if ($aktif) {
                throw new AturanBisnisException('Unit ini sudah memiliki rekening '.mb_strtolower(self::JENIS[$data['jenis']])." aktif ({$aktif->no_rekening}). Nonaktifkan rekening tersebut terlebih dahulu.");
            }
        }

        return $data;
    }

    /** Rekening aktif unit pada TA per jenis (pengeluaran: SPP UP/GU/TU & STS pengembalian; penerimaan: STS pendapatan). */
    public function aktif(int $idUnit, int $tahun, string $jenis = 'pengeluaran'): ?RekeningSkpd
    {
        return RekeningSkpd::query()->where('tahun_anggaran', $tahun)->where('id_unit', $idUnit)->where('jenis', $jenis)->where('is_active', true)->first();
    }

    /**
     * Salin rekening aktif TA sebelumnya ke unit berkode sama pada TA aktif yang belum punya rekening (dalam cakupan user).
     *
     * @return array{disalin: int, dilewati: int}
     */
    public function salinTahunLalu(): array
    {
        $tahun = $this->tahun();

        return DB::transaction(function () use ($tahun) {
            $unitBaru = Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->pluck('id', 'kode_unit');
            $sudah = RekeningSkpd::query()->where('tahun_anggaran', $tahun)->get(['id_unit', 'jenis'])->mapWithKeys(fn ($r) => [$r->id_unit.'|'.$r->jenis => true]);
            $nomorSudah = RekeningSkpd::query()->where('tahun_anggaran', $tahun)->pluck('no_rekening')->flip();
            $lama = RekeningSkpd::query()->join('unit', 'unit.id', '=', 'rekening_skpd.id_unit')
                ->where('rekening_skpd.tahun_anggaran', $tahun - 1)->where('rekening_skpd.is_active', true)
                ->get(['rekening_skpd.*', 'unit.kode_unit']);

            if ($lama->isEmpty()) {
                throw new AturanBisnisException('Tidak ada rekening SKPD aktif pada TA '.($tahun - 1).' untuk disalin.');
            }

            $disalin = 0;
            foreach ($lama as $r) {
                $idUnit = $unitBaru[$r->kode_unit] ?? null;
                if ($idUnit === null || isset($sudah[$idUnit.'|'.$r->jenis]) || isset($nomorSudah[$r->no_rekening])) {
                    continue;
                }
                RekeningSkpd::query()->create([
                    'tahun_anggaran' => $tahun, 'id_unit' => $idUnit, 'jenis' => $r->jenis, 'id_bank' => $r->id_bank,
                    'no_rekening' => $r->no_rekening, 'nama_rekening' => $r->nama_rekening, 'is_active' => true,
                ]);
                $sudah[$idUnit.'|'.$r->jenis] = true;
                $disalin++;
            }

            return ['disalin' => $disalin, 'dilewati' => $lama->count() - $disalin];
        });
    }

    private function dipakaiSpp(RekeningSkpd $model): bool
    {
        return DB::table('spp')->where('id_rekening_skpd', $model->id)->whereNull('deleted_at')->exists()
            || DB::table('sp2d')->where('id_rekening_skpd', $model->id)->exists()
            || DB::table('sts')->where('id_rekening_skpd', $model->id)->whereNull('deleted_at')->exists();
    }
}
