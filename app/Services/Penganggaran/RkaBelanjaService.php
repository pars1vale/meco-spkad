<?php

namespace App\Services\Penganggaran;

use App\Exceptions\AturanBisnisException;
use App\Models\Penganggaran\RkaKelompok;
use App\Models\Penganggaran\RkaRincian;
use App\Models\Penganggaran\SubKegBl;
use App\Models\Referensi\Akun;
use App\Models\Referensi\Satuan;
use App\Models\StandarHarga\StandarHarga;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * RKA belanja (langkah 8b): kelompok 2 tingkat (subtitle [#] > paket [-]) dan rincian komponen per sub_keg_bl.
 *
 * Aturan:
 *  - diubah hanya saat dokumen draft/ditolak dan gerbang jadwal `allow_rincian_belanja` terbuka untuk unitnya
 *  - komponen dari standar harga TA dokumen; akun harus akun belanja level 6 aktif yang dipetakan ke komponen
 *  - harga satuan = snapshot harga standar saat komponen dipilih (tidak ikut berubah bila standar harga diubah)
 *  - koefisien 1–4 baris; volume_total = Π volume; total = volume_total × harga × (1 + PPN%), dibulatkan 2 desimal
 *  - sumber dana rincian harus sumber dana dokumen ini; Σ rincian (pagu_rincian, di-cache) ≤ pagu indikatif
 */
class RkaBelanjaService
{
    public const MAKS_KOEFISIEN = 4;

    public const LEVEL_AKUN = 6;

    public function __construct(
        private readonly RenjaService $renja,
        private readonly DokumenWorkflowService $workflow,
    ) {}

    /** Dokumen dalam cakupan unit user & TA aktif. */
    public function dokumen(int $id): SubKegBl
    {
        return $this->renja->cari($id);
    }

    /** Kelompok dokumen berurutan: subtitle lalu paketnya. */
    public function kelompok(SubKegBl $m): Collection
    {
        return $m->kelompok()->orderBy('urutan')->orderBy('id')->get();
    }

    /** @return Collection<int, RkaRincian> */
    public function rincian(SubKegBl $m): Collection
    {
        return RkaRincian::query()->whereIn('id_kelompok', $m->kelompok()->select('id'))
            ->with(['akun', 'koefisien.satuan', 'satuan', 'sumberdanaSubkeg.sumberDana', 'standarHarga'])
            ->orderBy('urutan')->orderBy('id')->get();
    }

    // ------------------------------------------------------------------ kelompok

    /** @param  array{tipe?: string, id_induk?: ?int, uraian: string, urutan?: ?int}  $data */
    public function simpanKelompok(SubKegBl $m, array $data, ?RkaKelompok $k = null): RkaKelompok
    {
        return DB::transaction(function () use ($m, $data, $k) {
            $m = $this->kunciDokumen($m);
            $k ??= new RkaKelompok(['id_sub_keg_bl' => $m->id, 'tipe' => $data['tipe']]);

            if ($k->tipe === 'paket') {
                $induk = $m->kelompok()->where('tipe', 'subtitle')->whereKey($data['id_induk'] ?? 0)->first()
                    ?? throw new AturanBisnisException('Paket harus berada di bawah salah satu subtitle sub kegiatan ini.');
                $k->id_induk = $induk->id;
            } else {
                $k->id_induk = null;
            }

            $k->uraian = $data['uraian'];
            $k->urutan = $data['urutan'] ?? $k->urutan ?? ((int) $m->kelompok()->max('urutan') + 1);
            $k->save();

            return $k;
        });
    }

    public function hapusKelompok(SubKegBl $m, RkaKelompok $k): void
    {
        DB::transaction(function () use ($m, $k) {
            $this->kunciDokumen($m);
            if ($k->anak()->exists()) {
                throw new AturanBisnisException("Subtitle \"{$k->uraian}\" masih memiliki paket; hapus paketnya terlebih dahulu.");
            }
            if ($k->rincian()->exists()) {
                throw new AturanBisnisException("\"{$k->uraian}\" masih memiliki rincian; hapus atau pindahkan rinciannya terlebih dahulu.");
            }
            $k->delete();
        });
    }

    // ------------------------------------------------------------------ rincian

    /**
     * @param  array{id_kelompok: int, id_standar_harga: int, id_akun: int, id_sumberdana_subkeg: int,
     *               spesifikasi_komponen?: ?string, ppn_persen?: numeric-string|null,
     *               koefisien: array<int, array{volume: numeric-string, id_satuan: int}>}  $data
     */
    public function simpanRincian(SubKegBl $m, array $data, ?RkaRincian $r = null): RkaRincian
    {
        return DB::transaction(function () use ($m, $data, $r) {
            $m = $this->kunciDokumen($m);

            $kelompok = $m->kelompok()->whereKey($data['id_kelompok'])->first()
                ?? throw new AturanBisnisException('Kelompok tidak ditemukan pada sub kegiatan ini.');
            if ($kelompok->tipe === 'subtitle' && $kelompok->anak()->exists()) {
                throw new AturanBisnisException("Subtitle \"{$kelompok->uraian}\" memiliki paket; pilih paketnya sebagai kelompok rincian.");
            }

            $sh = StandarHarga::query()->whereKey($data['id_standar_harga'])->where('tahun_anggaran', $m->tahun_anggaran)->where('active', true)->first()
                ?? throw new AturanBisnisException("Komponen standar harga tidak ditemukan atau tidak aktif pada TA {$m->tahun_anggaran}.");
            $akun = $this->queryAkun($m->tahun_anggaran)->whereKey($data['id_akun'])
                ->whereHas('standarHarga', fn ($q) => $q->whereKey($sh->id))->first()
                ?? throw new AturanBisnisException("Akun belanja tidak dipetakan ke komponen \"{$sh->nama_standar_harga}\" atau tidak aktif.");
            $dana = $m->sumberdana()->whereKey($data['id_sumberdana_subkeg'])->first()
                ?? throw new AturanBisnisException('Sumber dana harus salah satu sumber dana sub kegiatan ini.');

            $koef = array_values($data['koefisien']);
            if ($koef === [] || count($koef) > self::MAKS_KOEFISIEN) {
                throw new AturanBisnisException('Koefisien diisi 1 sampai '.self::MAKS_KOEFISIEN.' baris.');
            }
            $idSatuan = array_unique(array_map(fn ($b) => (int) $b['id_satuan'], $koef));
            if (Satuan::query()->whereKey($idSatuan)->count() !== count($idSatuan)) {
                throw new AturanBisnisException('Satuan koefisien tidak ditemukan.');
            }

            // harga snapshot: tetap bila komponen tidak diganti
            $harga = ($r && (int) $r->id_standar_harga === $sh->id) ? (string) $r->harga_satuan : (string) $sh->harga;
            $ppn = bcadd((string) ($data['ppn_persen'] ?? '0'), '0', 2);
            [$volume, $total] = self::hitung(array_column($koef, 'volume'), $harga, $ppn);

            $r ??= new RkaRincian(['urutan' => (int) RkaRincian::query()->where('id_kelompok', $kelompok->id)->max('urutan') + 1, 'is_aktif' => true]);
            $r->fill([
                'id_kelompok' => $kelompok->id, 'id_akun' => $akun->id, 'id_standar_harga' => $sh->id, 'id_sumberdana_subkeg' => $dana->id,
                'id_satuan' => $sh->id_satuan, 'nama_komponen' => $sh->nama_standar_harga,
                'spesifikasi_komponen' => ($data['spesifikasi_komponen'] ?? null) ?: $sh->spesifikasi,
                'harga_satuan' => $harga, 'ppn_persen' => $ppn,
            ])->forceFill(['volume_total' => $volume, 'total_harga' => $total])->save();
            if ($r->id_rincian_akar === null) {
                $r->forceFill(['id_rincian_akar' => $r->id])->save();
            }

            $r->koefisien()->delete();
            foreach ($koef as $i => $b) {
                $r->koefisien()->create(['urutan' => $i + 1, 'volume' => $b['volume'], 'id_satuan' => $b['id_satuan']]);
            }

            $this->hitungPagu($m);

            return $r;
        });
    }

    public function hapusRincian(SubKegBl $m, RkaRincian $r): void
    {
        DB::transaction(function () use ($m, $r) {
            $m = $this->kunciDokumen($m);
            $r->delete();
            $this->hitungPagu($m);
        });
    }

    /** Rincian milik dokumen ini (404 selainnya). */
    public function cariRincian(SubKegBl $m, int $id): RkaRincian
    {
        return RkaRincian::query()->whereIn('id_kelompok', $m->kelompok()->select('id'))->findOrFail($id);
    }

    public function cariKelompok(SubKegBl $m, int $id): RkaKelompok
    {
        return $m->kelompok()->findOrFail($id);
    }

    /**
     * Hitung ulang cache pagu_rincian dan tolak bila melebihi pagu indikatif (transaksi pemanggil dibatalkan).
     */
    public function hitungPagu(SubKegBl $m): string
    {
        $total = bcadd((string) RkaRincian::query()->whereIn('id_kelompok', $m->kelompok()->select('id'))->where('is_aktif', true)->sum('total_harga'), '0', 2);

        if (bccomp($total, (string) $m->pagu_indikatif, 2) > 0) {
            throw new AturanBisnisException(sprintf('Total rincian (%s) melebihi pagu indikatif (%s).', RenjaService::rupiah($total), RenjaService::rupiah($m->pagu_indikatif)));
        }

        $m->forceFill(['pagu_rincian' => $total])->save();

        return $total;
    }

    /**
     * volume_total = Π volume (4 desimal), total = volume × harga × (100 + PPN) / 100, dibulatkan setengah ke atas 2 desimal.
     *
     * @param  array<int, numeric-string|int|float>  $volume
     * @return array{0: string, 1: string}
     */
    public static function hitung(array $volume, string $harga, string $ppn): array
    {
        $v = '1';
        foreach ($volume as $x) {
            $v = bcmul($v, (string) $x, 4);
        }
        $mentah = bcdiv(bcmul(bcmul($v, $harga, 6), bcadd('100', $ppn, 2), 8), '100', 8);

        return [$v, bcadd($mentah, '0.005', 2)];
    }

    // ------------------------------------------------------------------ pilihan

    /** Akun belanja daun (level 6) aktif pada TA. */
    public function queryAkun(int $tahun): Builder
    {
        return Akun::query()->where('tahun_anggaran', $tahun)->where('jenis_akun', 'belanja')
            ->where('level', self::LEVEL_AKUN)->where('active', true);
    }

    /**
     * Pilihan komponen untuk select2: hanya standar harga aktif TA dokumen yang punya akun belanja terpetakan.
     *
     * @return array{results: array, pagination: array{more: bool}}
     */
    public function opsiKomponen(SubKegBl $m, string $q, int $halaman = 1): array
    {
        $per = 20;
        $akun = $this->queryAkun($m->tahun_anggaran);
        $hasil = StandarHarga::query()->where('tahun_anggaran', $m->tahun_anggaran)->where('active', true)
            ->whereHas('akunBelanja', fn ($a) => $a->whereIn('akun.id', (clone $akun)->select('id')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('kode_standar_harga', 'like', "%$q%")->orWhere('nama_standar_harga', 'like', "%$q%")))
            ->with(['satuan', 'akunBelanja' => fn ($a) => $a->whereIn('akun.id', (clone $akun)->select('id'))->orderBy('kode_akun')])
            ->orderBy('kode_standar_harga')->skip(($halaman - 1) * $per)->take($per + 1)->get();

        return [
            'results' => $hasil->take($per)->map(fn ($s) => [
                'id' => $s->id,
                'text' => "{$s->kode_standar_harga} – {$s->nama_standar_harga} (".RenjaService::rupiah($s->harga)." / {$s->satuan->nama_satuan})",
                'nama' => $s->nama_standar_harga, 'spesifikasi' => $s->spesifikasi, 'harga' => $s->harga, 'tipe' => $s->tipe_standar_harga,
                'satuan' => $s->satuan->nama_satuan,
                'akun' => $s->akunBelanja->map(fn ($a) => ['id' => $a->id, 'text' => "{$a->kode_akun} {$a->nama_akun}"])->values(),
            ])->values()->all(),
            'pagination' => ['more' => $hasil->count() > $per],
        ];
    }

    // ------------------------------------------------------------------ salin antarjadwal

    /**
     * Salin kelompok, rincian & koefisien dari sub kegiatan asal ke salinannya (dipanggil RenjaService::salinDariSumber).
     * id_rincian_akar dipertahankan (garis versi lintas jadwal); harga snapshot ikut disalin.
     *
     * @param  array<int, int>  $petaDana  id sub_keg_bl_sumberdana asal → baru
     */
    public function salin(SubKegBl $asal, SubKegBl $baru, array $petaDana): void
    {
        $petaKelompok = [];
        foreach ($asal->kelompok()->orderByRaw('id_induk IS NOT NULL')->orderBy('id')->get() as $k) {
            $petaKelompok[$k->id] = $baru->kelompok()->create([
                'tipe' => $k->tipe, 'urutan' => $k->urutan, 'uraian' => $k->uraian, 'id_induk' => $k->id_induk ? $petaKelompok[$k->id_induk] : null,
            ])->id;
        }

        foreach ($this->rincian($asal) as $r) {
            $b = new RkaRincian($r->only(['id_akun', 'id_standar_harga', 'id_satuan', 'nama_komponen', 'spesifikasi_komponen', 'harga_satuan', 'ppn_persen', 'urutan', 'is_aktif'])
                + ['id_kelompok' => $petaKelompok[$r->id_kelompok], 'id_sumberdana_subkeg' => $petaDana[$r->id_sumberdana_subkeg], 'id_rincian_asal' => $r->id]);
            $b->forceFill(['volume_total' => $r->volume_total, 'total_harga' => $r->total_harga, 'id_rincian_akar' => $r->id_rincian_akar ?? $r->id])->save();
            $b->koefisien()->createMany($r->koefisien->map->only(['urutan', 'volume', 'id_satuan'])->all());
        }

        $baru->forceFill(['pagu_rincian' => $asal->pagu_rincian])->save();
    }

    // ------------------------------------------------------------------ syarat ajukan

    /**
     * Bila sudah ada rincian: tiap sumber dana harus sama dengan Σ rincian yang memakainya.
     *
     * @return array<int, string> daftar masalah
     */
    public function cekSumberDana(SubKegBl $m): array
    {
        if (bccomp((string) $m->pagu_rincian, '0', 2) <= 0) {
            return [];
        }

        $perDana = RkaRincian::query()->whereIn('id_kelompok', $m->kelompok()->select('id'))->where('is_aktif', true)
            ->groupBy('id_sumberdana_subkeg')->selectRaw('id_sumberdana_subkeg, SUM(total_harga) AS total')->pluck('total', 'id_sumberdana_subkeg');

        $masalah = [];
        foreach ($m->sumberdana()->with('sumberDana')->get() as $d) {
            $rinci = (string) ($perDana[$d->id] ?? '0');
            if (bccomp((string) $d->nominal, $rinci, 2) !== 0) {
                $masalah[] = sprintf('sumber dana %s (%s) tidak sama dengan total rincian yang memakainya (%s)',
                    $d->sumberDana->nama_dana, RenjaService::rupiah($d->nominal), RenjaService::rupiah($rinci));
            }
        }

        return $masalah;
    }

    // ------------------------------------------------------------------ bantuan

    /** Kunci baris dokumen dan pastikan boleh diubah (status & gerbang allow_rincian_belanja). */
    private function kunciDokumen(SubKegBl $m): SubKegBl
    {
        $m = SubKegBl::query()->lockForUpdate()->with('jadwal')->findOrFail($m->id);
        $this->workflow->pastikanBolehDiubah($m);
        $this->renja->cekGerbang($m, 'allow_rincian_belanja');

        return $m;
    }
}
