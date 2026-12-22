<?php

namespace App\Services\Laporan;

use App\Models\Penjadwalan\Jadwal;
use App\Models\User;
use App\Services\Penganggaran\RkaPembiayaanService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 13d1: Laporan Anggaran — Rekap APBD pada satu jadwal (bawaan jadwal acuan Dashboard Anggaran), dibatasi
 * cakupan unit user dan opsional satu unit (beserta sub unitnya).
 *
 * Nilai belanja = pagu acuan sub kegiatan (pagu rincian bila sudah dirinci, selainnya pagu indikatif), sama dengan
 * Dashboard Anggaran. Pengelompokan yang butuh rincian (akun, sumber dana) menampilkan sub kegiatan yang belum
 * dirinci sebagai baris tersendiri, sehingga total tetap sama dengan total belanja. Pengelompokan per label tidak
 * aditif (satu sub kegiatan bisa ber-label lebih dari satu).
 *
 * Baris hasil: ['level' => 1|2|3, 'kode', 'nama', 'sub_kegiatan' => int|null, 'nilai' => [kolom => string]].
 */
class LaporanAnggaranService
{
    public const PER = ['skpd' => 'SKPD', 'urusan' => 'Urusan / Bidang Urusan', 'program' => 'Program / Kegiatan', 'akun' => 'Akun (struktur APBD)',
        'sumber_dana' => 'Sumber Dana', 'label' => 'Label'];

    public const LABEL = ['prioritas' => 'Label Prioritas', 'spm' => 'Standar Pelayanan Minimal (SPM)', 'kemiskinan' => 'Kemiskinan Ekstrem'];

    public const KOLOM = ['pendapatan' => 'Pendapatan', 'belanja' => 'Belanja', 'penerimaan' => 'Penerimaan Pembiayaan', 'pengeluaran' => 'Pengeluaran Pembiayaan'];

    private const PAGU = 'CASE WHEN s.pagu_rincian > 0 THEN s.pagu_rincian ELSE s.pagu_indikatif END';

    /** @param  list<int>|null  $unitIds  null = semua unit */
    private function __construct(private readonly Jadwal $jadwal, private readonly ?array $unitIds) {}

    /** Batas unit: cakupan user ∩ (unit terpilih + sub unitnya). */
    public static function untuk(Jadwal $jadwal, User $user, ?int $idUnit = null): self
    {
        $ids = $user->aksesSemuaUnit() ? null : $user->unitIdsAkses((int) $jadwal->tahun_anggaran);
        if ($idUnit !== null) {
            $pilih = DB::table('unit')->where('id', $idUnit)->orWhere('id_induk', $idUnit)->pluck('id')->map(fn ($v) => (int) $v)->all();
            $ids = $ids === null ? $pilih : array_values(array_intersect($ids, $pilih));
        }

        return new self($jadwal, $ids);
    }

    /** Ringkasan APBD. @return array<string, string> */
    public function ringkasan(): array
    {
        $belanja = $this->jumlah($this->subKeg()->selectRaw('SUM('.self::PAGU.') AS n'));
        $pendapatan = $this->jumlah($this->rka('rka_pendapatan')->selectRaw('SUM(x.nilai) AS n'));
        $arah = fn (string $a) => $this->jumlah($this->rka('rka_pembiayaan')->where('a.kode_akun', 'like', RkaPembiayaanService::ARAH[$a].'%')->selectRaw('SUM(x.nilai) AS n'));
        $terima = $arah('penerimaan');
        $keluar = $arah('pengeluaran');
        $surplus = bcsub($pendapatan, $belanja, 2);
        $netto = bcsub($terima, $keluar, 2);

        return ['pendapatan' => $pendapatan, 'belanja' => $belanja, 'surplus' => $surplus, 'penerimaan' => $terima, 'pengeluaran' => $keluar,
            'netto' => $netto, 'silpa' => bcadd($surplus, $netto, 2)];
    }

    /**
     * @return array{kolom: array<string, string>, baris: list<array>, total: array<string, string>|null, catatan: ?string}
     */
    public function rekap(string $per, string $label = 'prioritas'): array
    {
        return match ($per) {
            'skpd' => $this->perSkpd(),
            'urusan' => $this->perHierarki('urusan'),
            'program' => $this->perHierarki('program'),
            'akun' => $this->perAkun(),
            'sumber_dana' => $this->perSumberDana(),
            'label' => $this->perLabel($label),
        };
    }

    // ------------------------------------------------------------------ pengelompokan

    private function perSkpd(): array
    {
        $skpd = fn (Builder $q, string $kolomUnit) => $q->join('unit as u', 'u.id', '=', $kolomUnit)
            ->join('unit as skpd', 'skpd.id', '=', DB::raw('COALESCE(u.id_induk, u.id)'))->groupBy('skpd.id');
        $belanja = $skpd($this->subKeg(), 's.id_unit')->selectRaw('skpd.id, COUNT(*) AS n, SUM('.self::PAGU.') AS t')->get()->keyBy('id');
        $pendapatan = $skpd($this->rka('rka_pendapatan'), 'x.id_unit')->selectRaw('skpd.id, SUM(x.nilai) AS t')->pluck('t', 'id');
        $pembiayaan = fn (string $a) => $skpd($this->rka('rka_pembiayaan'), 'x.id_unit')->where('a.kode_akun', 'like', RkaPembiayaanService::ARAH[$a].'%')
            ->selectRaw('skpd.id, SUM(x.nilai) AS t')->pluck('t', 'id');
        $terima = $pembiayaan('penerimaan');
        $keluar = $pembiayaan('pengeluaran');

        $ids = collect([$belanja->keys(), $pendapatan->keys(), $terima->keys(), $keluar->keys()])->flatten()->unique();
        $baris = DB::table('unit')->whereIn('id', $ids)->orderBy('kode_unit')->get(['id', 'kode_unit', 'nama_unit'])
            ->map(fn ($u) => $this->baris(1, $u->kode_unit, $u->nama_unit, (int) ($belanja[$u->id]->n ?? 0), [
                'pendapatan' => $pendapatan[$u->id] ?? 0, 'belanja' => $belanja[$u->id]->t ?? 0, 'penerimaan' => $terima[$u->id] ?? 0, 'pengeluaran' => $keluar[$u->id] ?? 0,
            ]))->all();

        return ['kolom' => self::KOLOM, 'baris' => $baris, 'total' => $this->total($baris, array_keys(self::KOLOM)), 'catatan' => 'Sub unit digabung ke SKPD induknya.'];
    }

    /** urusan → bidang urusan, atau program → kegiatan; nilai = belanja (pagu acuan sub kegiatan). */
    private function perHierarki(string $jenis): array
    {
        [$a, $b] = $jenis === 'urusan'
            ? [['ur.id', 'ur.kode_urusan', 'ur.nama_urusan'], ['bu.id', 'bu.kode_bidang_urusan', 'bu.nama_bidang_urusan']]
            : [['p.id', 'p.kode_program', 'p.nama_program'], ['k.id', 'k.kode_kegiatan', 'k.nama_kegiatan']];
        $data = $this->subKeg()->join('sub_kegiatan as sk', 'sk.id', '=', 's.id_sub_kegiatan')->join('kegiatan as k', 'k.id', '=', 'sk.id_kegiatan')
            ->join('program as p', 'p.id', '=', 'k.id_program')->join('bidang_urusan as bu', 'bu.id', '=', 'p.id_bidang_urusan')
            ->join('urusan as ur', 'ur.id', '=', 'bu.id_urusan')
            ->groupBy($a[0], $b[0])
            ->selectRaw("$a[0] AS ia, MAX($a[1]) AS ka, MAX($a[2]) AS na, $b[0] AS ib, MAX($b[1]) AS kb, MAX($b[2]) AS nb, COUNT(*) AS n, SUM(".self::PAGU.') AS t')
            ->get();

        $baris = [];
        foreach ($data->groupBy('ia')->sortBy(fn ($g) => $this->urutKode($g->first()->ka)) as $g) {
            $baris[] = $this->baris(1, $g->first()->ka, $g->first()->na, (int) $g->sum('n'), ['belanja' => $this->jumlahKoleksi($g, 't')]);
            foreach ($g->sortBy(fn ($r) => $this->urutKode($r->kb)) as $r) {
                $baris[] = $this->baris(2, $r->kb, $r->nb, (int) $r->n, ['belanja' => $r->t]);
            }
        }

        return ['kolom' => ['belanja' => 'Belanja'], 'baris' => $baris, 'total' => $this->total($baris, ['belanja']),
            'catatan' => null];
    }

    /** Struktur APBD: akun level 1 (4/5/6), 2 (kelompok) dan 3 (jenis). */
    private function perAkun(): array
    {
        $jenis = 'SUBSTRING_INDEX(a.kode_akun, \'.\', 3)';
        $belanja = DB::table('rka_rincian as r')->join('rka_kelompok as kl', 'kl.id', '=', 'r.id_kelompok')
            ->joinSub($this->subKeg()->select('s.id'), 's', 's.id', '=', 'kl.id_sub_keg_bl')
            ->join('akun as a', 'a.id', '=', 'r.id_akun')->where('r.is_aktif', true)->whereNull('r.deleted_at')->whereNull('kl.deleted_at')
            ->groupByRaw($jenis)->selectRaw("$jenis AS kode, SUM(r.total_harga) AS t")->pluck('t', 'kode');
        $belumRinci = $this->belumDirinci()->selectRaw('COUNT(*) AS n, SUM(s.pagu_indikatif) AS t')->first();
        $lain = fn (string $tabel) => $this->rka($tabel)->groupByRaw($jenis)->selectRaw("$jenis AS kode, SUM(x.nilai) AS t")->pluck('t', 'kode');
        $nilai = $lain('rka_pendapatan')->union($belanja)->union($lain('rka_pembiayaan'));

        // sub kegiatan belum dirinci: pagu indikatif sebagai kelompok semu '5.x' di bawah belanja (total belanja tetap utuh)
        if ((int) $belumRinci->n > 0) {
            $nilai['5.x'] = $belumRinci->t;
        }

        $induk = fn (string $k, int $lv) => $k === '5.x' ? ($lv === 1 ? '5' : '5.x') : implode('.', array_slice(explode('.', $k), 0, $lv));
        $nama = DB::table('akun')->where('tahun_anggaran', $this->jadwal->tahun_anggaran)
            ->whereIn('kode_akun', $nilai->keys()->flatMap(fn ($k) => [$induk($k, 1), $induk($k, 2), $k])->unique())->pluck('nama_akun', 'kode_akun');
        $nama['5.x'] = 'Belanja belum dirinci (pagu indikatif '.$belumRinci->n.' sub kegiatan)';
        $jumlah = fn ($daftar) => $daftar->reduce(fn ($c, $k) => bcadd($c, $this->angka($nilai[$k]), 2), '0.00');

        $baris = [];
        foreach ($nilai->keys()->groupBy(fn ($k) => $induk($k, 1))->sortKeys() as $k1 => $d1) {
            $k1 = (string) $k1; // groupBy menjadikan kunci numerik '6' integer
            // pembiayaan: level 1 = netto (penerimaan 6.1 − pengeluaran 6.2), bukan penjumlahan keduanya
            $n1 = $k1 === '6' ? bcsub($jumlah($d1->filter(fn ($k) => str_starts_with($k, '6.1'))), $jumlah($d1->filter(fn ($k) => str_starts_with($k, '6.2'))), 2) : $jumlah($d1);
            $baris[] = $this->baris(1, $k1, ($nama[$k1] ?? '-').($k1 === '6' ? ' (NETTO)' : ''), null, ['nilai' => $n1]);
            foreach ($d1->groupBy(fn ($k) => $induk($k, 2))->sortKeys() as $k2 => $d2) {
                $baris[] = $this->baris(2, $k2, $nama[$k2] ?? '-', $k2 === '5.x' ? (int) $belumRinci->n : null, ['nilai' => $jumlah($d2)]);
                foreach ($d2->reject(fn ($k) => $k === '5.x')->sort() as $k3) {
                    $baris[] = $this->baris(3, $k3, $nama[$k3] ?? '-', null, ['nilai' => $nilai[$k3]]);
                }
            }
        }

        return ['kolom' => ['nilai' => 'Anggaran'], 'baris' => $baris, 'total' => null,
            'catatan' => 'Pendapatan & pembiayaan dari RKA pendapatan/pembiayaan; belanja dari rincian aktif (sub kegiatan belum dirinci memakai pagu indikatif); baris 6 = pembiayaan netto (penerimaan − pengeluaran).'];
    }

    private function perSumberDana(): array
    {
        $dirinci = DB::table('rka_rincian as r')->join('rka_kelompok as kl', 'kl.id', '=', 'r.id_kelompok')
            ->joinSub($this->subKeg()->select('s.id'), 's', 's.id', '=', 'kl.id_sub_keg_bl')
            ->join('sub_keg_bl_sumberdana as sd', 'sd.id', '=', 'r.id_sumberdana_subkeg')->join('sumber_dana as d', 'd.id', '=', 'sd.id_sumber_dana')
            ->where('r.is_aktif', true)->whereNull('r.deleted_at')->whereNull('kl.deleted_at')
            ->groupBy('d.id', 'd.kode_dana', 'd.nama_dana')
            ->selectRaw('d.kode_dana, d.nama_dana, COUNT(DISTINCT s.id) AS n, SUM(r.total_harga) AS t')->orderBy('d.kode_dana')->get();
        $baris = $dirinci->map(fn ($r) => $this->baris(1, $r->kode_dana, $r->nama_dana, (int) $r->n, ['belanja' => $r->t]))->all();

        $belum = $this->belumDirinci()->selectRaw('COUNT(*) AS n, SUM(s.pagu_indikatif) AS t')->first();
        if ((int) $belum->n > 0) {
            $baris[] = $this->baris(1, '-', 'Belum dirinci (pagu indikatif)', (int) $belum->n, ['belanja' => $belum->t]);
        }

        return ['kolom' => ['belanja' => 'Belanja'], 'baris' => $baris, 'total' => $this->total($baris, ['belanja']),
            'catatan' => 'Belanja per sumber dana dari rincian aktif; jumlah sub kegiatan dapat berulang bila memakai lebih dari satu sumber dana.'];
    }

    private function perLabel(string $jenis): array
    {
        $q = $this->subKeg();
        $q = match ($jenis) {
            'prioritas' => $q->join('sub_keg_bl_label as sl', 'sl.id_sub_keg_bl', '=', 's.id')->join('label_prioritas as l', 'l.id', '=', 'sl.id_label_prioritas')
                ->groupBy('l.id')->selectRaw("l.id, MAX(l.level) AS kode, MAX(l.nama_label) AS nama"),
            'spm' => $q->join('mapping_spm_subkegiatan as m', fn ($j) => $j->on('m.id_sub_kegiatan', '=', 's.id_sub_kegiatan')->where('m.tahun_anggaran', $this->jadwal->tahun_anggaran)->where('m.active', true))
                ->join('spm_label as l', 'l.id', '=', 'm.id_spm_label')->groupBy('l.id')->selectRaw("l.id, MAX(CONCAT(l.abjad_spm, ' · ', l.kode_layanan)) AS kode, MAX(CONCAT(l.spm_teks, ' — ', l.layanan_teks)) AS nama"),
            'kemiskinan' => $q->join('mapping_kemiskinan_subkegiatan as m', fn ($j) => $j->on('m.id_sub_kegiatan', '=', 's.id_sub_kegiatan')->where('m.tahun_anggaran', $this->jadwal->tahun_anggaran)->where('m.active', true))
                ->join('kemiskinan_label as l', 'l.id', '=', 'm.id_kemiskinan_label')->groupBy('l.id')->selectRaw("l.id, '' AS kode, MAX(l.kelompok_teks) AS nama"),
        };
        $data = $q->selectRaw('COUNT(DISTINCT s.id) AS n, SUM('.self::PAGU.') AS t')->get()->sortBy('kode');
        $baris = $data->map(fn ($r) => $this->baris(1, (string) $r->kode, (string) $r->nama, (int) $r->n, ['belanja' => $r->t]))->values()->all();

        $kolomLabel = match ($jenis) {
            'prioritas' => ['sub_keg_bl_label', 'id_sub_keg_bl', 's.id'],
            'spm' => ['mapping_spm_subkegiatan', 'id_sub_kegiatan', 's.id_sub_kegiatan'],
            'kemiskinan' => ['mapping_kemiskinan_subkegiatan', 'id_sub_kegiatan', 's.id_sub_kegiatan'],
        };
        $berlabel = $this->subKeg()->whereIn($kolomLabel[2], DB::table($kolomLabel[0])->when($jenis !== 'prioritas',
            fn ($m) => $m->where('tahun_anggaran', $this->jadwal->tahun_anggaran)->where('active', true))->select($kolomLabel[1]))
            ->selectRaw('COUNT(*) AS n, SUM('.self::PAGU.') AS t')->first();
        $semua = $this->subKeg()->selectRaw('COUNT(*) AS n, SUM('.self::PAGU.') AS t')->first();

        return ['kolom' => ['belanja' => 'Belanja'], 'baris' => $baris,
            'total' => null,
            'ringkas_label' => ['berlabel' => $this->baris(0, '', 'Sub kegiatan berlabel', (int) $berlabel->n, ['belanja' => $berlabel->t]),
                'tanpa' => $this->baris(0, '', 'Tanpa label', (int) $semua->n - (int) $berlabel->n, ['belanja' => bcsub($this->angka($semua->t), $this->angka($berlabel->t), 2)])],
            'catatan' => 'Satu sub kegiatan dapat memiliki lebih dari satu label, sehingga jumlah per label tidak dijumlahkan.'];
    }

    // ------------------------------------------------------------------ bantuan

    /** Sub kegiatan berpagu indikatif yang belum dirinci (pagu acuannya = pagu indikatif). */
    private function belumDirinci(): Builder
    {
        return $this->subKeg()->where('s.pagu_rincian', '<=', 0)->where('s.pagu_indikatif', '>', 0);
    }

    private function subKeg(): Builder
    {
        return DB::table('sub_keg_bl as s')->where('s.id_jadwal', $this->jadwal->id)->whereNull('s.deleted_at')
            ->when($this->unitIds !== null, fn ($q) => $q->whereIn('s.id_unit', $this->unitIds));
    }

    /** rka_pendapatan / rka_pembiayaan sebagai x, join akun sebagai a. */
    private function rka(string $tabel): Builder
    {
        return DB::table("$tabel as x")->join('akun as a', 'a.id', '=', 'x.id_akun')->where('x.id_jadwal', $this->jadwal->id)->whereNull('x.deleted_at')
            ->when($this->unitIds !== null, fn ($q) => $q->whereIn('x.id_unit', $this->unitIds));
    }

    private function baris(int $level, string $kode, string $nama, ?int $n, array $nilai): array
    {
        return ['level' => $level, 'kode' => $kode, 'nama' => $nama, 'sub_kegiatan' => $n, 'nilai' => array_map(fn ($v) => $this->angka($v), $nilai)];
    }

    /** @param  list<array>  $baris */
    private function total(array $baris, array $kolom): array
    {
        $atas = array_filter($baris, fn ($b) => $b['level'] === 1);

        return collect($kolom)->mapWithKeys(fn ($k) => [$k => array_reduce($atas, fn ($c, $b) => bcadd($c, $b['nilai'][$k] ?? '0', 2), '0.00')])->all();
    }

    private function jumlah(Builder $q): string
    {
        return $this->angka($q->value('n'));
    }

    private function jumlahKoleksi($koleksi, string $kunci): string
    {
        return $koleksi->reduce(fn ($c, $r) => bcadd($c, $this->angka(is_array($r) ? $r[$kunci] : $r->$kunci), 2), '0.00');
    }

    private function angka(mixed $v): string
    {
        return bcadd((string) ($v ?? '0'), '0', 2);
    }

    /** Urut kode bertitik secara numerik: '1.10' setelah '1.9'. */
    private function urutKode(?string $kode): string
    {
        return collect(explode('.', (string) $kode))->map(fn ($p) => str_pad($p, 6, '0', STR_PAD_LEFT))->implode('.');
    }
}
