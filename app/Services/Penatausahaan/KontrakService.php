<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penatausahaan\Kontrak;
use App\Models\Penatausahaan\PihakKetiga;
use App\Models\Penjadwalan\Jadwal;
use App\Services\Dpa\DpaService;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 11d (F13): kontrak pengadaan per unit & sub kegiatan, dikelola PPK-SKPD; acuan SPP LS barang/jasa (12b).
 *
 * Aturan:
 *  - unit pada TA aktif dalam cakupan akses; sub kegiatan harus ada di DPA belanja SAH (disahkan BUD/dikunci) unit
 *    tersebut pada jadwal DPA aktif; kunci sub kegiatan = nomenklatur (bukan sub_keg_bl) agar berlaku lintas versi jadwal;
 *  - nomor kontrak unik per unit-TA (termasuk kontrak yang sudah dihapus, karena dijaga indeks unik);
 *  - nilai > 0; Σ nilai kontrak berstatus aktif/selesai pada unit-sub kegiatan ≤ anggaran DPA sub kegiatan itu;
 *  - tanggal mulai ≤ tanggal selesai; pihak ketiga harus aktif saat dipilih;
 *  - sudah dirujuk SPP (bukan dibatalkan): unit, sub kegiatan & pihak ketiga terkunci, nilai ≥ Σ SPP tersebut,
 *    dan kontrak tidak dapat dihapus.
 *  - realisasi (tampilan) = Σ bruto SP2D terbit/cair atas SPP yang merujuk kontrak.
 */
class KontrakService extends MasterDataService
{
    public const STATUS = ['aktif' => 'Aktif', 'selesai' => 'Selesai', 'putus' => 'Putus'];

    protected function model(): string
    {
        return Kontrak::class;
    }

    public function kolomCari(): array
    {
        return ['kontrak.nomor_kontrak', 'unit.nama_unit', 'sub_kegiatan.kode_lengkap', 'sub_kegiatan.nama_sub_kegiatan', 'pihak_ketiga.nama'];
    }

    public function urutDefault(): ?string
    {
        return 'kontrak.tanggal_kontrak';
    }

    public function query(array $filter = []): Builder
    {
        $realisasi = DB::table('sp2d')->join('spm', 'spm.id', '=', 'sp2d.id_spm')->join('spp', 'spp.id', '=', 'spm.id_spp')
            ->whereColumn('spp.id_kontrak', 'kontrak.id')->whereIn('sp2d.status', ['diterbitkan', 'dicairkan'])->whereNull('sp2d.deleted_at')
            ->selectRaw('COALESCE(SUM(sp2d.nilai_brutto), 0)');

        return Kontrak::query()->select('kontrak.*')->selectSub($realisasi, 'realisasi')
            ->join('unit', 'unit.id', '=', 'kontrak.id_unit')
            ->join('sub_kegiatan', 'sub_kegiatan.id', '=', 'kontrak.id_sub_kegiatan')
            ->join('pihak_ketiga', 'pihak_ketiga.id', '=', 'kontrak.id_pihak_ketiga')
            ->where('kontrak.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with(['unit', 'subKegiatan', 'pihakKetiga'])
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('kontrak.id_unit', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('kontrak.status', $v));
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
        return $model->nomor_kontrak.' – '.$model->pihakKetiga->nama;
    }

    public function jadwalDpaAktif(): ?Jadwal
    {
        return Jadwal::query()->where('tahun_anggaran', $this->tahun())->where('is_dpa_aktif', true)->first();
    }

    /**
     * Sub kegiatan unit yang ber-DPA belanja sah pada jadwal DPA aktif, beserta anggarannya (pilihan form).
     *
     * @return Collection<int, object{id_sub_kegiatan: int, kode_lengkap: string, nama_sub_kegiatan: string, anggaran: string}>
     */
    public function subKegiatanDpa(int $idUnit, string $kata = ''): Collection
    {
        $jadwal = $this->jadwalDpaAktif();
        if ($jadwal === null) {
            return collect();
        }

        return DB::table('dpa as d')
            ->join('dpa_rincian as r', 'r.id_dpa', '=', 'd.id')
            ->join('sub_keg_bl as s', 's.id', '=', 'd.id_sub_keg_bl')
            ->join('sub_kegiatan as sk', 'sk.id', '=', 's.id_sub_kegiatan')
            ->where('d.id_jadwal', $jadwal->id)->where('d.jenis', 'belanja')->whereIn('d.status', DpaService::STATUS_SAH)->whereNull('d.deleted_at')
            ->where('s.id_unit', $idUnit)
            ->when($kata !== '', fn ($q) => $q->where(fn ($w) => $w->where('sk.kode_lengkap', 'like', '%'.addcslashes($kata, '%_\\').'%')
                ->orWhere('sk.nama_sub_kegiatan', 'like', '%'.addcslashes($kata, '%_\\').'%')))
            ->groupBy('s.id_sub_kegiatan', 'sk.kode_lengkap', 'sk.nama_sub_kegiatan')
            ->orderBy('sk.kode_lengkap')
            ->selectRaw('s.id_sub_kegiatan, sk.kode_lengkap, sk.nama_sub_kegiatan, SUM(r.total_harga) AS anggaran')
            ->get();
    }

    protected function siapkan(array $data, Model $model): array
    {
        /** @var Kontrak $model */
        $data['nomor_kontrak'] = trim($data['nomor_kontrak']);
        $terpakai = $model->exists ? $this->terpakaiSpp($model) : '0';

        if ($model->exists) {
            $data['tahun_anggaran'] = $model->tahun_anggaran;
            if (bccomp($terpakai, '0', 2) > 0) {
                foreach (['id_unit' => 'unit', 'id_sub_kegiatan' => 'sub kegiatan', 'id_pihak_ketiga' => 'pihak ketiga'] as $k => $teks) {
                    if ((int) $data[$k] !== (int) $model->$k) {
                        throw new AturanBisnisException("Kontrak ini sudah dipakai SPP: $teks tidak dapat diubah.");
                    }
                }
            }
        } else {
            $data['tahun_anggaran'] = $this->tahun();
        }

        $unitBerubah = ! $model->exists || (int) $data['id_unit'] !== (int) $model->id_unit;
        if ($unitBerubah) {
            Unit::query()->where('tahun_anggaran', $data['tahun_anggaran'])->aksesUnit()->find($data['id_unit'] ?? 0)
                ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');
        }

        if (! $model->exists || (int) $data['id_pihak_ketiga'] !== (int) $model->id_pihak_ketiga) {
            PihakKetiga::query()->where('active', true)->find($data['id_pihak_ketiga'])
                ?? throw new AturanBisnisException('Pihak ketiga tidak ditemukan atau sudah nonaktif.');
        }

        if (! empty($data['tanggal_mulai']) && ! empty($data['tanggal_selesai']) && $data['tanggal_selesai'] < $data['tanggal_mulai']) {
            throw new AturanBisnisException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        $nomorDipakai = Kontrak::withTrashed()->where('tahun_anggaran', $data['tahun_anggaran'])->where('id_unit', $data['id_unit'])
            ->where('nomor_kontrak', $data['nomor_kontrak'])->when($model->exists, fn ($q) => $q->whereKeyNot($model->id))->first();
        if ($nomorDipakai) {
            throw new AturanBisnisException("Nomor kontrak {$data['nomor_kontrak']} sudah dipakai unit ini pada TA {$data['tahun_anggaran']}"
                .($nomorDipakai->trashed() ? ' (kontrak yang sudah dihapus).' : '.'));
        }

        if (bccomp((string) $data['nilai_kontrak'], $terpakai, 2) < 0) {
            throw new AturanBisnisException('Nilai kontrak tidak boleh di bawah SPP yang sudah merujuknya (Rp '.$this->rupiah($terpakai).').');
        }

        $this->cekAnggaran($data, $model);

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        if (bccomp($this->terpakaiSpp($model), '0', 2) > 0) {
            throw new AturanBisnisException("Kontrak {$model->nomor_kontrak} sudah dipakai SPP dan tidak dapat dihapus.");
        }
    }

    /** Sub kegiatan harus ber-DPA sah pada jadwal DPA aktif; Σ kontrak aktif/selesai ≤ anggaran DPA. */
    private function cekAnggaran(array $data, Kontrak $model): void
    {
        $berubah = ! $model->exists || (int) $data['id_unit'] !== (int) $model->id_unit || (int) $data['id_sub_kegiatan'] !== (int) $model->id_sub_kegiatan;
        $jadwal = $this->jadwalDpaAktif();
        if ($jadwal === null) {
            if ($berubah) {
                throw new AturanBisnisException('Belum ada jadwal DPA aktif pada TA ini. Kontrak dicatat atas sub kegiatan DPA aktif (menu Penjadwalan → Jadwal).');
            }

            return;
        }

        $dpa = $this->subKegiatanDpa((int) $data['id_unit'])->firstWhere('id_sub_kegiatan', (int) $data['id_sub_kegiatan']);
        if ($dpa === null) {
            if ($berubah) {
                throw new AturanBisnisException("Sub kegiatan ini tidak ada di DPA belanja unit yang disahkan pada jadwal \"{$jadwal->nama_jadwal}\".");
            }

            return;
        }

        if (($data['status'] ?? 'aktif') === 'putus') {
            return;
        }

        $lain = (string) (Kontrak::query()->where('tahun_anggaran', $data['tahun_anggaran'])->where('id_unit', $data['id_unit'])
            ->where('id_sub_kegiatan', $data['id_sub_kegiatan'])->whereIn('status', ['aktif', 'selesai'])
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->id))->sum('nilai_kontrak') ?: '0');
        $total = bcadd($lain, (string) $data['nilai_kontrak'], 2);
        if (bccomp($total, (string) $dpa->anggaran, 2) > 0) {
            throw new AturanBisnisException("Σ nilai kontrak sub kegiatan {$dpa->kode_lengkap} (Rp {$this->rupiah($total)}) melebihi anggaran DPA Rp {$this->rupiah((string) $dpa->anggaran)}"
                .(bccomp($lain, '0', 2) > 0 ? " (kontrak lain Rp {$this->rupiah($lain)})." : '.'));
        }
    }

    /** Σ SPP (bukan dibatalkan) yang merujuk kontrak. */
    private function terpakaiSpp(Model $model): string
    {
        return (string) (DB::table('spp')->where('id_kontrak', $model->id)->where('status', '!=', 'dibatalkan')->whereNull('deleted_at')->sum('nilai_spp') ?: '0');
    }

    private function rupiah(string $nilai): string
    {
        return number_format((float) $nilai, 2, ',', '.');
    }
}
