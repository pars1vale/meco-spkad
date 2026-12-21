<?php

namespace App\Services\Penatausahaan;

use App\Models\Penatausahaan\PenerimaanPembiayaan;
use App\Models\Penatausahaan\Sp2d;
use App\Models\Penatausahaan\Spj;
use App\Models\Penatausahaan\Spm;
use App\Models\Penatausahaan\Spp;
use App\Models\Penatausahaan\Sts;
use App\Models\Penatausahaan\Tbp;
use App\Models\Spd\Spd;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Langkah 13a: Dashboard Penatausahaan (F00). Semua angka pada TA aktif dan dibatasi cakupan unit user.
 *
 *  - kartu: SPP menunggu verifikasi, SPM menunggu BUD, SP2D terbit bulan ini, SPJ UP/GU belum di-GU-kan,
 *           dan (12g5, bagi yang dapat melihat penerimaan) pendapatan diterima BUD
 *  - tugas saya: antrian yang menunggu tindakan user, hanya untuk permission yang ia punya
 *  - grafik: Σ netto SP2D terbit/cair per bulan, LS vs UP/GU/TU
 */
class DashboardPenatausahaanService
{
    public function __construct(private readonly int $tahun, private readonly User $user) {}

    public static function untuk(User $user): self
    {
        return new self((int) session('tahun_anggaran', now()->year), $user);
    }

    /** @return list<array{kunci: string, judul: string, jumlah: int, nilai: string, ket: string, warna: string, ikon: string}> */
    public function kartu(): array
    {
        $bulan = now()->month;
        $sp2dBulan = $this->sp2d()->whereIn('sp2d.status', SisaPaguService::SP2D_SAH)->whereMonth('sp2d.tanggal_sp2d', $bulan)
            ->whereYear('sp2d.tanggal_sp2d', $this->tahun);

        $kartu = [
            $this->satuKartu('spp_menunggu', 'SPP menunggu verifikasi', $this->spp()->whereIn('spp.status', ['diajukan', 'diverifikasi_ppk']), 'spp.nilai_spp',
                'diajukan bendahara, belum disetujui PPK-SKPD', 'info', 'ki-document'),
            $this->satuKartu('spm_menunggu', 'SPM menunggu BUD', $this->spm()->where('spm.status', 'diajukan_ke_bud'), 'spm.nilai_spm',
                'dikirim PA/KPA, belum diterima BUD', 'warning', 'ki-send'),
            $this->satuKartu('sp2d_bulan', 'SP2D terbit bulan ini', $sp2dBulan, 'sp2d.nilai_netto',
                'netto, '.\App\Services\Spd\KebijakanSpdService::BULAN[$bulan].' '.$this->tahun, 'success', 'ki-dollar'),
            $this->satuKartu('spj_belum_gu', 'SPJ belum di-GU-kan', $this->spjBelumGu(), 'spj.total_spj',
                'SPJ UP/GU disahkan tanpa SPP GU', 'primary', 'ki-notepad'),
        ];
        if ($this->user->can('tbp.view') || $this->user->can('monitoring-pendapatan.view')) {
            $kartu[] = $this->satuKartu('pendapatan_diterima', 'Pendapatan diterima BUD', $this->sts()->where('sts.jenis', 'PENDAPATAN')->where('sts.status', 'diterima_bud'),
                'sts.total', 'realisasi pendapatan (STS diterima) TA '.$this->tahun, 'success', 'ki-entrance-left');
        }
        if ($this->user->can('monitoring-pembiayaan.view')) {
            $kartu[] = $this->kartuPembiayaan();
        }

        return $kartu;
    }

    /**
     * Antrian yang menunggu tindakan user (hanya yang jumlahnya > 0).
     *
     * @return list<array{judul: string, jumlah: int, nilai: string, url: string}>
     */
    public function tugas(): array
    {
        $u = $this->user;
        $daftar = [
            ['spd.ajukan', 'SPD draft perlu diajukan', fn () => $this->spd()->where('spd.status', 'draft'), null, 'spd.index'],
            ['spd.otorisasi', 'SPD menunggu otorisasi', fn () => $this->spd()->where('spd.status', 'diajukan'), null, 'spd.otorisasi.index'],
            ['spp.ajukan', 'SPP draft / ditolak perlu diajukan', fn () => $this->spp()->whereIn('spp.status', ['draft', 'ditolak']), 'spp.nilai_spp', 'penatausahaan.spp.index'],
            ['spp.verifikasi', 'SPP menunggu verifikasi', fn () => $this->spp()->whereIn('spp.status', ['diajukan', 'diverifikasi_ppk']), 'spp.nilai_spp',
                'penatausahaan.spp.verifikasi.index'],
            ['spp.create', 'SPJ UP/GU siap diajukan SPP GU', fn () => $this->spjBelumGu(), 'spj.total_spj', 'penatausahaan.spp.index'],
            ['spm.create', 'SPP disetujui menunggu SPM', fn () => $this->spp()->where('spp.status', 'disetujui')->whereDoesntHave('spmAktif'), 'spp.nilai_spp',
                'penatausahaan.spm.index'],
            ['spm.kirim-bud', 'SPM draft menunggu tanda tangan PA/KPA', fn () => $this->spm()->where('spm.status', 'draft'), 'spm.nilai_spm', 'penatausahaan.spm.index'],
            ['spm.terima-bud', 'SPM menunggu diterima BUD', fn () => $this->spm()->where('spm.status', 'diajukan_ke_bud'), 'spm.nilai_spm', 'penatausahaan.sp2d.index'],
            ['sp2d.terbitkan', 'SPM diterima menunggu SP2D', fn () => $this->spm()->where('spm.status', 'diterima_bud')->whereDoesntHave('sp2dAktif'), 'spm.nilai_bersih',
                'penatausahaan.sp2d.index'],
            ['sp2d.cairkan', 'SP2D terbit belum dicairkan', fn () => $this->sp2d()->where('sp2d.status', 'diterbitkan'), 'sp2d.nilai_netto', 'penatausahaan.sp2d.index'],
            ['spj.ajukan', 'SPJ draft / ditolak perlu diajukan', fn () => $this->spj()->whereIn('spj.status', ['draft', 'ditolak']), 'spj.total_spj', 'penatausahaan.spj.index'],
            ['spj.sahkan', 'SPJ menunggu pengesahan', fn () => $this->spj()->where('spj.status', 'diajukan'), 'spj.total_spj', 'penatausahaan.spj.pengesahan.index'],
            // 12g penerimaan
            ['tbp.terbitkan', 'TBP draft perlu diterbitkan', fn () => $this->tbp()->where('tbp.status', 'draft'), 'tbp.total', 'penatausahaan.tbp.index'],
            ['sts.create', 'TBP terbit belum disetor ke RKUD', fn () => $this->tbp()->where('tbp.status', 'diterbitkan')
                ->whereDoesntHave('stsRincian', fn ($q) => $q->whereHas('sts', fn ($s) => $s->whereIn('status', RealisasiPendapatanService::STS_AKTIF))), 'tbp.total', 'penatausahaan.sts.index'],
            ['sts.ajukan', 'STS pendapatan draft / ditolak perlu diajukan', fn () => $this->sts()->where('sts.jenis', 'PENDAPATAN')->whereIn('sts.status', ['draft', 'ditolak']),
                'sts.total', 'penatausahaan.sts.index'],
            ['sts-pengembalian.ajukan', 'STS pengembalian draft / ditolak perlu diajukan', fn () => $this->sts()->where('sts.jenis', '!=', 'PENDAPATAN')
                ->whereIn('sts.status', ['draft', 'ditolak']), 'sts.total', 'penatausahaan.sts-pengembalian.index'],
            // 12h pembiayaan
            ['penerimaan-pembiayaan.ajukan', 'Penerimaan pembiayaan draft / ditolak perlu diajukan', fn () => $this->penerimaanPembiayaan()
                ->whereIn('penerimaan_pembiayaan.status', ['draft', 'ditolak']), 'penerimaan_pembiayaan.nilai', 'penatausahaan.penerimaan-pembiayaan.index'],
            ['penerimaan-pembiayaan.sahkan', 'Penerimaan pembiayaan menunggu pengesahan', fn () => $this->penerimaanPembiayaan()
                ->where('penerimaan_pembiayaan.status', 'diajukan'), 'penerimaan_pembiayaan.nilai', 'penatausahaan.penerimaan-pembiayaan.index'],
            ['sts.terima', 'STS menunggu diterima (Penerimaan Kas)', fn () => $this->sts()->where('sts.status', 'diajukan'), 'sts.total', 'penatausahaan.sts.penerimaan.index'],
        ];

        $hasil = [];
        foreach ($daftar as [$izin, $judul, $query, $kolom, $route]) {
            if (! $u->can($izin)) {
                continue;
            }
            $q = $query();
            $jumlah = (clone $q)->count();
            if ($jumlah > 0) {
                $hasil[] = ['judul' => $judul, 'jumlah' => $jumlah, 'nilai' => $kolom ? $this->jumlah($q, $kolom) : null, 'url' => route($route)];
            }
        }

        return $hasil;
    }

    /** @return array{bulan: list<string>, ls: list<float>, kas: list<float>} Σ netto SP2D sah per bulan. */
    public function grafikSp2d(): array
    {
        $baris = $this->sp2d()->whereIn('sp2d.status', SisaPaguService::SP2D_SAH)
            ->selectRaw("MONTH(sp2d.tanggal_sp2d) AS bulan, CASE WHEN spm.jenis IN ('LS_GAJI','LS_BARJAS','LS_LAINNYA','LS_PEMBIAYAAN') THEN 'ls' ELSE 'kas' END AS kelompok, SUM(sp2d.nilai_netto) AS n")
            ->groupBy('bulan', 'kelompok')->toBase()->get();

        $ls = array_fill(1, 12, 0.0);
        $kas = array_fill(1, 12, 0.0);
        foreach ($baris as $b) {
            $b->kelompok === 'ls' ? $ls[(int) $b->bulan] = (float) $b->n : $kas[(int) $b->bulan] = (float) $b->n;
        }

        return ['bulan' => array_values(array_map(fn ($n) => mb_substr($n, 0, 3), \App\Services\Spd\KebijakanSpdService::BULAN)),
            'ls' => array_values($ls), 'kas' => array_values($kas)];
    }

    // ------------------------------------------------------------------ query dasar (TA aktif, cakupan unit)

    private function spp(): Builder
    {
        return Spp::query()->where('spp.tahun_anggaran', $this->tahun)->aksesUnit($this->user);
    }

    private function spm(): Builder
    {
        return Spm::query()->where('spm.tahun_anggaran', $this->tahun)->aksesUnit($this->user);
    }

    private function sp2d(): Builder
    {
        return Sp2d::query()->join('spm', 'spm.id', '=', 'sp2d.id_spm')->where('sp2d.tahun_anggaran', $this->tahun)
            ->whereIn('spm.id', Spm::query()->aksesUnit($this->user)->select('spm.id'));
    }

    private function spj(): Builder
    {
        return Spj::query()->where('spj.tahun_anggaran', $this->tahun)->aksesUnit($this->user);
    }

    private function tbp(): Builder
    {
        return Tbp::query()->where('tbp.tahun_anggaran', $this->tahun)->aksesUnit($this->user);
    }

    private function sts(): Builder
    {
        return Sts::query()->where('sts.tahun_anggaran', $this->tahun)->aksesUnit($this->user);
    }

    private function penerimaanPembiayaan(): Builder
    {
        return PenerimaanPembiayaan::query()->where('penerimaan_pembiayaan.tahun_anggaran', $this->tahun)->aksesUnit($this->user);
    }

    /** Kartu pembiayaan netto: realisasi penerimaan (disahkan) − pengeluaran (SP2D LS Pembiayaan sah); jumlah = transaksi terealisasi. */
    private function kartuPembiayaan(): array
    {
        $terima = $this->penerimaanPembiayaan()->where('penerimaan_pembiayaan.status', 'disahkan');
        $keluar = $this->sp2d()->whereIn('sp2d.status', SisaPaguService::SP2D_SAH)->where('spm.jenis', SppService::PEMBIAYAAN);
        $nTerima = $this->jumlah($terima, 'penerimaan_pembiayaan.nilai');
        $nKeluar = $this->jumlah($keluar, 'sp2d.nilai_brutto');
        $rp = fn ($v) => number_format((float) $v, 0, ',', '.');

        return ['kunci' => 'pembiayaan_netto', 'judul' => 'Pembiayaan netto', 'jumlah' => (clone $terima)->count() + (clone $keluar)->count(),
            'nilai' => bcsub($nTerima, $nKeluar, 2), 'ket' => 'penerimaan Rp '.$rp($nTerima).' − pengeluaran Rp '.$rp($nKeluar), 'warna' => 'dark', 'ikon' => 'ki-bank'];
    }

    private function spd(): Builder
    {
        return Spd::query()->where('spd.tahun_anggaran', $this->tahun)->aksesUnit($this->user);
    }

    /** SPJ UP/GU disahkan yang belum dirujuk SPP GU (bukan dibatalkan). */
    private function spjBelumGu(): Builder
    {
        return $this->spj()->where('spj.jenis', 'UP_GU')->where('spj.status', 'disahkan_ppk')
            ->whereNotIn('spj.id', Spp::query()->select('id_spj')->whereNotNull('id_spj')->where('status', '!=', 'dibatalkan'));
    }

    private function satuKartu(string $kunci, string $judul, Builder $q, string $kolom, string $ket, string $warna, string $ikon): array
    {
        return ['kunci' => $kunci, 'judul' => $judul, 'jumlah' => (clone $q)->count(), 'nilai' => $this->jumlah($q, $kolom), 'ket' => $ket,
            'warna' => $warna, 'ikon' => $ikon];
    }

    private function jumlah(Builder $q, string $kolom): string
    {
        return bcadd((string) ((clone $q)->sum($kolom) ?: '0'), '0', 2);
    }
}
