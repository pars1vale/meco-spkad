<?php

namespace App\Services\Spd;

use App\Exceptions\AturanBisnisException;
use App\Models\Organisasi\Unit;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Spd\Akpd;
use App\Models\Spd\Spd;
use App\Services\Dpa\DpaService;
use App\Services\Kepegawaian\PejabatService;
use App\Services\MasterData\MasterDataService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 10: SPD (F18 daftar, F19 form, F20 otorisasi).
 *
 * Header SPD per SKPD (unit tanpa induk; rincian mencakup sub unitnya) per periode kebijakan, pada jadwal DPA aktif.
 * Satu SPD aktif (bukan dibatalkan) per SKPD-periode-jadwal: koreksi = batalkan lalu buat baru; jadwal
 * pergeseran/perubahan boleh menerbitkan SPD tambahan pada periode yang sama.
 *
 * Rincian diisi pada level penerbitan kebijakan (SKPD/program/kegiatan/sub kegiatan/rekening), dari DPA belanja
 * yang sah (disahkan BUD/dikunci) pada jadwal SPD. Batas per baris:
 *   akumulasi SPD lain (bukan dibatalkan) + SPD ini ≤ anggaran kas kumulatif s.d. akhir periode ≤ anggaran DPA.
 *   Anggaran kas = AKPD SKPD yang sudah divalidasi BUD pada jadwal SPD (langkah 12i3); bila belum ada, RAK penetapan.
 * Pengeluaran pembiayaan (langkah 12h4): SPD SKPKD juga memuat rekening 6.2 DPA pembiayaan sah (level 'pembiayaan',
 * kunci 'b{id_akun}', selalu per rekening). Batasnya anggaran DPA pembiayaan dan, bila AKPD pembiayaan SKPD sudah
 * divalidasi (12i5), AKPD pembiayaan kumulatif s.d. akhir periode.
 * Kunci baris memakai nomenklatur (unit, sub kegiatan, akun; program/kegiatan) bukan id sub_keg_bl, sehingga
 * akumulasi berlanjut lintas versi jadwal (murni → pergeseran → perubahan).
 *
 * Alur (config/dokumen_workflow.php): draft → ajukan → diajukan → otorisasi (nomor resmi, penandatangan BUD /
 * Kuasa BUD = pelaku) → diotorisasi_bud → kunci → dikunci; kembalikan (alasan) diajukan → draft;
 * batal (alasan) dari status apa pun → dibatalkan.
 */
class SpdService extends MasterDataService
{
    public const STATUS = [
        'draft' => 'Draft', 'diajukan' => 'Diajukan', 'diotorisasi_bud' => 'Diotorisasi BUD', 'dikunci' => 'Dikunci', 'dibatalkan' => 'Dibatalkan',
    ];

    public const AKSI = ['ajukan', 'kembalikan', 'otorisasi', 'kunci', 'batal'];

    public const STATUS_SAH = ['diotorisasi_bud', 'dikunci'];

    public function __construct(
        private readonly DokumenWorkflowService $workflow,
        private readonly KebijakanSpdService $kebijakan,
    ) {}

    protected function model(): string
    {
        return Spd::class;
    }

    public function kolomCari(): array
    {
        return ['spd.nomor_spd', 'unit.kode_unit', 'unit.nama_unit'];
    }

    public function urutDefault(): ?string
    {
        return 'spd.id';
    }

    public function query(array $filter = []): Builder
    {
        return Spd::query()->select('spd.*')
            ->join('unit', 'unit.id', '=', 'spd.id_unit')
            ->where('spd.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->with(['unit', 'jadwal'])
            ->withSum('rincian as total', 'nilai')
            ->when($filter['jadwal'] ?? null, fn ($q, $v) => $q->where('spd.id_jadwal', $v))
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where('spd.id_unit', $v))
            ->when($filter['periode'] ?? null, fn ($q, $v) => $q->where('spd.urutan_periode', $v))
            ->when($filter['bulan'] ?? null, fn ($q, $v) => $q->where('spd.bulan_terbit', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('spd.status', $v));
    }

    public function cari(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function label(Model $model): string
    {
        return ($model->nomor_spd ?: 'Draft SPD #'.$model->id).' · '.$model->unit->nama_unit.' · '.KebijakanSpdService::teksPeriode($model);
    }

    /** Jadwal DPA aktif TA berjalan (wajib untuk membuat & memproses SPD). */
    public function jadwalDpaAktif(): ?Jadwal
    {
        return Jadwal::query()->where('tahun_anggaran', $this->tahun())->where('is_dpa_aktif', true)->first();
    }

    // ------------------------------------------------------------------ header (buat / ubah draft)

    protected function siapkan(array $data, Model $model): array
    {
        /** @var Spd $model */
        $k = $this->kebijakan->wajib();
        $periode = KebijakanSpdService::daftarPeriode($k)[(int) $data['urutan_periode']]
            ?? throw new AturanBisnisException('Periode tidak sesuai kebijakan SPD.');

        if ($model->exists) {
            $this->workflow->pastikanBolehDiubah($model);
            $idUnit = (int) $model->id_unit;
            $jadwal = $model->jadwal;
            $data['id_unit'] = $idUnit; // unit terkunci setelah dibuat
        } else {
            $jadwal = $this->jadwalDpaAktif() ?? throw new AturanBisnisException('Belum ada jadwal DPA aktif pada TA ini. SPD dibuat dari DPA aktif (menu Penjadwalan → Jadwal).');
            $unit = Unit::query()->where('tahun_anggaran', $this->tahun())->whereNull('id_induk')->aksesUnit()->find($data['id_unit'] ?? 0)
                ?? throw new AturanBisnisException('Unit harus SKPD pada TA aktif dalam cakupan akses Anda.');
            $idUnit = $unit->id;
            if (! $this->dasarDpa($jadwal->id, $idUnit)->exists() && ! $this->dasarPembiayaan($jadwal->id, $idUnit)->exists()) {
                throw new AturanBisnisException("SKPD ini belum memiliki DPA belanja atau pengeluaran pembiayaan yang disahkan pada jadwal \"{$jadwal->nama_jadwal}\".");
            }
            $data += ['id_jadwal' => $jadwal->id, 'tahun_anggaran' => $this->tahun(), 'id_kebijakan_spd' => $k->id, 'tanggal_dibuat' => now()->toDateString()];
        }

        $this->pastikanSatuAktif($idUnit, $jadwal->id, $periode['urutan'], $model->id);

        return $data + [
            'jenis_periode' => KebijakanSpdService::jenisPeriode($k->periodeSpd),
            'periode_bulan_awal' => $periode['awal'],
            'periode_bulan_akhir' => $periode['akhir'],
        ];
    }

    // ------------------------------------------------------------------ rincian

    /**
     * Baris rincian pada level kebijakan untuk SPD ini.
     *
     * @return array{level: string, baris: array<string, array<string, mixed>>, total: array<string, string>, sumber: string}
     */
    public function rincianTabel(Spd $spd): array
    {
        $level = $this->levelSpd($spd);
        $baris = [];

        $sumber = $this->sumberKas($spd->id_jadwal, $spd->id_unit);
        foreach ($this->dasarDpa($spd->id_jadwal, $spd->id_unit, $spd->periode_bulan_akhir)->get() as $r) {
            $kunci = self::kunci($level, $r);
            $b = &$baris[$kunci];
            $b ??= self::identitas($level, $r) + ['anggaran' => '0.00', 'rak' => '0.00', 'akumulasi' => '0.00', 'nilai' => '0.00', 'id_sub_keg_bl' => $r->id_sub_keg_bl];
            $b['anggaran'] = bcadd($b['anggaran'], (string) $r->anggaran, 2);
            $b['rak'] = bcadd($b['rak'], (string) $r->rak, 2);
            unset($b);
        }
        $akpdPembiayaan = $this->akpdValid($spd->id_jadwal, $spd->id_unit, AkpdService::PEMBIAYAAN);
        foreach ($this->dasarPembiayaan($spd->id_jadwal, $spd->id_unit, $akpdPembiayaan, $spd->periode_bulan_akhir)->get() as $r) {
            $baris['b'.$r->id_akun] = ['kode' => $r->kode_akun, 'nama' => $r->nama_akun, 'id_akun' => (int) $r->id_akun, 'pembiayaan' => true,
                'grup' => ['Pengeluaran Pembiayaan'.($akpdPembiayaan ? ' (batas AKPD pembiayaan)' : '')], 'urut' => '~',
                'anggaran' => bcadd((string) $r->anggaran, '0', 2), 'sumber_kas' => $akpdPembiayaan ? 'AKPD pembiayaan' : 'anggaran',
                'rak' => bcadd((string) ($akpdPembiayaan ? $r->kas : $r->anggaran), '0', 2), 'akumulasi' => '0.00', 'nilai' => '0.00'];
        }

        foreach ($this->akumulasi($spd, $level) as $kunci => $nilai) {
            if (isset($baris[$kunci])) {
                $baris[$kunci]['akumulasi'] = $nilai;
            }
        }
        foreach ($spd->rincian()->leftJoin('sub_keg_bl as s', 's.id', '=', 'spd_rincian.id_sub_keg_bl')
            ->get(['spd_rincian.*', 's.id_unit as s_unit', 's.id_sub_kegiatan as s_sub']) as $r) {
            $kunci = self::kunciRincian($level, $r, $spd->id_unit);
            if (isset($baris[$kunci])) {
                $baris[$kunci]['nilai'] = bcadd($baris[$kunci]['nilai'], (string) $r->nilai, 2);
            } else {
                $baris[$kunci] = ['kode' => '?', 'nama' => 'Baris tidak lagi ada di DPA', 'anggaran' => '0.00', 'rak' => '0.00', 'akumulasi' => '0.00', 'nilai' => (string) $r->nilai, 'hilang' => true];
            }
        }

        $total = ['anggaran' => '0', 'rak' => '0', 'akumulasi' => '0', 'nilai' => '0', 'batas' => '0', 'sisa' => '0'];
        foreach ($baris as &$b) {
            $b['batas'] = self::maks0(bcsub(self::min($b['rak'], $b['anggaran']), $b['akumulasi'], 2));
            $b['sisa'] = bcsub(bcsub($b['anggaran'], $b['akumulasi'], 2), $b['nilai'], 2);
            foreach ($total as $k => $v) {
                $total[$k] = bcadd($v, $b[$k], 2);
            }
        }
        unset($b);
        uasort($baris, fn ($a, $b) => [$a['urut'] ?? '', $a['kode']] <=> [$b['urut'] ?? '', $b['kode']]);

        return ['level' => $level, 'baris' => $baris, 'total' => $total, 'sumber' => $sumber];
    }

    /**
     * Simpan nilai rincian (kunci baris => nilai). Nilai 0 / kosong tidak disimpan; nilai yang tidak dikirim dihapus.
     *
     * @param  array<string, mixed>  $nilai
     */
    public function simpanRincian(Spd $spd, array $nilai): void
    {
        DB::transaction(function () use ($spd, $nilai) {
            $spd = Spd::query()->lockForUpdate()->findOrFail($spd->id);
            $this->workflow->pastikanBolehDiubah($spd);
            $tabel = $this->rincianTabel($spd);
            $simpan = [];

            foreach ($nilai as $kunci => $v) {
                $v = trim((string) $v);
                if ($v === '' || bccomp($v, '0', 2) === 0) {
                    continue;
                }
                if (! is_numeric($v) || bccomp($v, '0', 2) < 0) {
                    throw new AturanBisnisException('Nilai SPD harus angka ≥ 0.');
                }
                $b = $tabel['baris'][$kunci] ?? null;
                if ($b === null || ($b['hilang'] ?? false)) {
                    throw new AturanBisnisException('Baris rincian tidak ditemukan pada DPA SKPD ini.');
                }
                $b['nilai'] = bcadd($v, '0', 2);
                if ($pesan = self::pesanBatas($b, $tabel['sumber'])) {
                    throw new AturanBisnisException($pesan);
                }
                if ($b['pembiayaan'] ?? false) {
                    $simpan[] = ['id_spd' => $spd->id, 'level' => 'pembiayaan', 'id_program' => null, 'id_kegiatan' => null, 'id_sub_keg_bl' => null,
                        'id_akun' => $b['id_akun'], 'nilai' => $b['nilai'], 'created_at' => now(), 'updated_at' => now()];

                    continue;
                }
                $simpan[] = ['id_spd' => $spd->id, 'level' => $tabel['level'], 'id_program' => $b['id_program'] ?? null, 'id_kegiatan' => $b['id_kegiatan'] ?? null,
                    'id_sub_keg_bl' => $b['ref_sub_keg_bl'] ?? null, 'id_akun' => $b['id_akun'] ?? null, 'nilai' => $b['nilai'],
                    'created_at' => now(), 'updated_at' => now()];
            }

            $spd->rincian()->delete();
            foreach (array_chunk($simpan, 500) as $potong) {
                DB::table('spd_rincian')->insert($potong);
            }
            $spd->touch();
        });
    }

    /**
     * Masalah yang menghalangi ajukan/otorisasi.
     *
     * @return array<int, string>
     */
    public function periksa(Spd $spd, ?array $tabel = null): array
    {
        $tabel ??= $this->rincianTabel($spd);
        $masalah = [];

        if (! Jadwal::query()->whereKey($spd->id_jadwal)->where('is_dpa_aktif', true)->exists()) {
            $masalah[] = 'Jadwal SPD bukan lagi jadwal DPA aktif; batalkan SPD ini dan buat SPD baru pada DPA aktif.';
        }
        if (bccomp($tabel['total']['nilai'], '0', 2) <= 0) {
            $masalah[] = 'Rincian SPD belum diisi.';
        }
        foreach ($tabel['baris'] as $b) {
            if ($b['hilang'] ?? false) {
                $masalah[] = 'Ada rincian yang tidak lagi terdapat pada DPA; simpan ulang rincian.';
            } elseif ($pesan = self::pesanBatas($b, $tabel['sumber'])) {
                $masalah[] = $pesan;
            }
        }
        try {
            $this->pastikanSatuAktif($spd->id_unit, $spd->id_jadwal, $spd->urutan_periode, $spd->id);
        } catch (AturanBisnisException $e) {
            $masalah[] = $e->getMessage();
        }

        return array_values(array_unique($masalah));
    }

    // ------------------------------------------------------------------ alur status

    public function jalankan(Spd $spd, string $aksi, ?string $alasan = null): Spd
    {
        if (! in_array($aksi, self::AKSI, true)) {
            abort(404);
        }

        return $this->workflow->jalankan($spd, $aksi, $alasan, function (Spd $d) use ($aksi) {
            if (in_array($aksi, ['ajukan', 'otorisasi'], true) && $masalah = $this->periksa($d)) {
                throw new AturanBisnisException('SPD belum dapat '.($aksi === 'ajukan' ? 'diajukan' : 'diotorisasi').': '.$masalah[0]);
            }
            if ($aksi === 'otorisasi') {
                $this->isiOtorisasi($d);
            }
        });
    }

    public function aksiTersedia(Spd $spd): array
    {
        return array_values(array_intersect(self::AKSI, $this->workflow->aksiTersedia($spd)));
    }

    // ------------------------------------------------------------------ bantuan

    /** Penandatangan = pelaku otorisasi, yang harus menjabat BUD / Kuasa BUD aktif. */
    private function isiOtorisasi(Spd $d): void
    {
        [$pejabat, $dilewati] = app(PejabatService::class)->penandatanganPelaku(['BUD', 'KUASA_BUD'], (int) $d->tahun_anggaran);
        if ($dilewati) {
            $this->workflow->tandaiDilewati('pejabat');
        }
        if ($pejabat === null) {
            throw new AturanBisnisException('Anda belum ditetapkan sebagai BUD / Kuasa BUD aktif. Tetapkan di menu Pengaturan → Pejabat Pengelola Keuangan.');
        }
        $pegawai = $pejabat->pegawai;

        $profil = $pejabat->pegawai->pegawaiProfil;
        $d->forceFill([
            'tanggal_otorisasi' => now()->toDateString(), 'id_pegawai_otorisasi' => $pegawai->id,
            'ttd_nama' => $profil->nama, 'ttd_nip' => $profil->nip, 'ttd_jabatan' => $pejabat->jabatan->nama_jabatan,
        ]);
    }

    private function pastikanSatuAktif(int $idUnit, int $idJadwal, int $urutan, ?int $kecuali): void
    {
        $lain = Spd::query()->where('id_unit', $idUnit)->where('id_jadwal', $idJadwal)->where('urutan_periode', $urutan)
            ->where('status', '!=', 'dibatalkan')->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))->first();
        if ($lain) {
            throw new AturanBisnisException('SKPD ini sudah memiliki SPD aktif untuk periode tersebut pada jadwal yang sama ('
                .($lain->nomor_spd ?: 'draft #'.$lain->id).'). Batalkan SPD itu lebih dulu bila perlu diganti.');
        }
    }

    private function levelSpd(Spd $spd): string
    {
        return KebijakanSpdService::level($spd->kebijakanSpd()->with('penerbitanSpd')->firstOrFail()->penerbitanSpd);
    }

    /** Sumber anggaran kas SKPD pada jadwal: 'AKPD' bila AKPD belanja sudah divalidasi BUD, selainnya 'RAK'. */
    public function sumberKas(int $idJadwal, int $idUnit): string
    {
        return $this->akpdValid($idJadwal, $idUnit) ? 'AKPD' : 'RAK';
    }

    private function akpdValid(int $idJadwal, int $idUnit, string $jenis = AkpdService::BELANJA): ?int
    {
        $id = Akpd::query()->where('id_jadwal', $idJadwal)->where('id_unit', $idUnit)->where('jenis', $jenis)
            ->where('status', 'divalidasi')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Baris DPA belanja sah SKPD (dan sub unitnya) pada jadwal, per sub kegiatan & akun, + anggaran kas kumulatif s.d. $bulan
     * (kolom rak): AKPD tervalidasi per rincian DPA bila ada, selainnya RAK penetapan per rincian asal.
     */
    private function dasarDpa(int $idJadwal, int $idUnit, int $bulan = 12): \Illuminate\Database\Query\Builder
    {
        $akpd = $this->akpdValid($idJadwal, $idUnit);
        $rak = $akpd
            ? DB::table('akpd_rincian')->where('id_akpd', $akpd)->where('bulan', '<=', $bulan)->groupBy('id_dpa_rincian')->selectRaw('id_dpa_rincian AS kunci, SUM(nilai) AS nilai')
            : DB::table('rak_rincian')->where('bulan', '<=', $bulan)->groupBy('id_rincian')->selectRaw('id_rincian AS kunci, SUM(nilai) AS nilai');

        return DB::table('dpa as d')
            ->join('dpa_rincian as r', 'r.id_dpa', '=', 'd.id')
            ->join('sub_keg_bl as s', 's.id', '=', 'd.id_sub_keg_bl')
            ->join('unit as u', 'u.id', '=', 's.id_unit')
            ->join('sub_kegiatan as sk', 'sk.id', '=', 's.id_sub_kegiatan')
            ->join('kegiatan as kg', 'kg.id', '=', 'sk.id_kegiatan')
            ->join('program as pg', 'pg.id', '=', 'kg.id_program')
            ->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->leftJoinSub($rak, 'rak', 'rak.kunci', '=', $akpd ? 'r.id' : 'r.id_rincian_asal')
            ->where('d.id_jadwal', $idJadwal)->where('d.jenis', 'belanja')->whereIn('d.status', DpaService::STATUS_SAH)->whereNull('d.deleted_at')
            ->where(fn ($q) => $q->where('u.id', $idUnit)->orWhere('u.id_induk', $idUnit))
            ->groupBy('s.id', 's.id_unit', 'u.kode_unit', 'u.nama_unit', 's.id_sub_kegiatan', 'sk.kode_lengkap', 'sk.nama_sub_kegiatan',
                'kg.id', 'kg.kode_kegiatan', 'kg.nama_kegiatan', 'pg.id', 'pg.kode_program', 'pg.nama_program', 'a.id', 'a.kode_akun', 'a.nama_akun')
            ->selectRaw('s.id AS id_sub_keg_bl, s.id_unit, u.kode_unit, u.nama_unit, s.id_sub_kegiatan, sk.kode_lengkap, sk.nama_sub_kegiatan,
                kg.id AS id_kegiatan, kg.kode_kegiatan, kg.nama_kegiatan, pg.id AS id_program, pg.kode_program, pg.nama_program,
                a.id AS id_akun, a.kode_akun, a.nama_akun, SUM(r.total_harga) AS anggaran, SUM(COALESCE(rak.nilai, 0)) AS rak');
    }

    /**
     * Rekening pengeluaran pembiayaan (6.2) DPA pembiayaan sah SKPD (dan sub unitnya) pada jadwal, per akun; kolom kas =
     * AKPD pembiayaan ($idAkpd) kumulatif s.d. $bulan.
     */
    private function dasarPembiayaan(int $idJadwal, int $idUnit, ?int $idAkpd = null, int $bulan = 12): \Illuminate\Database\Query\Builder
    {
        $kas = DB::table('akpd_rincian')->where('id_akpd', $idAkpd ?? 0)->where('bulan', '<=', $bulan)
            ->groupBy('id_dpa_rincian')->selectRaw('id_dpa_rincian, SUM(nilai) AS nilai');

        return DB::table('dpa as d')->join('dpa_rincian as r', 'r.id_dpa', '=', 'd.id')->join('unit as u', 'u.id', '=', 'd.id_unit')
            ->join('akun as a', 'a.id', '=', 'r.id_akun')
            ->where('d.id_jadwal', $idJadwal)->where('d.jenis', 'pembiayaan')->whereIn('d.status', DpaService::STATUS_SAH)->whereNull('d.deleted_at')
            ->where('a.kode_akun', 'like', '6.2%')
            ->where(fn ($q) => $q->where('u.id', $idUnit)->orWhere('u.id_induk', $idUnit))
            ->leftJoinSub($kas, 'kas', 'kas.id_dpa_rincian', '=', 'r.id')
            ->groupBy('a.id', 'a.kode_akun', 'a.nama_akun')->orderBy('a.kode_akun')
            ->selectRaw('a.id AS id_akun, a.kode_akun, a.nama_akun, SUM(r.total_harga) AS anggaran, SUM(COALESCE(kas.nilai, 0)) AS kas');
    }

    /** Akumulasi SPD lain SKPD ini (bukan dibatalkan, semua jadwal TA) per kunci baris. @return array<string, string> */
    private function akumulasi(Spd $spd, string $level): array
    {
        $hasil = [];
        $rows = DB::table('spd_rincian as r')->join('spd as p', 'p.id', '=', 'r.id_spd')
            ->leftJoin('sub_keg_bl as s', 's.id', '=', 'r.id_sub_keg_bl')
            ->where('p.id_unit', $spd->id_unit)->where('p.tahun_anggaran', $spd->tahun_anggaran)
            ->where('p.status', '!=', 'dibatalkan')->whereNull('p.deleted_at')->where('p.id', '!=', $spd->id)->whereIn('r.level', [$level, 'pembiayaan'])
            ->get(['r.*', 's.id_unit as s_unit', 's.id_sub_kegiatan as s_sub']);
        foreach ($rows as $r) {
            $k = self::kunciRincian($level, $r, $spd->id_unit);
            $hasil[$k] = bcadd($hasil[$k] ?? '0', (string) $r->nilai, 2);
        }

        return $hasil;
    }

    /** Kunci baris SPD pada level kebijakan dari baris DPA (id_unit, id_sub_kegiatan, id_akun, id_program, id_kegiatan). Dipakai juga SisaPaguService. */
    public static function kunci(string $level, object $r): string
    {
        return match ($level) {
            'unit' => 'u',
            'program' => 'p'.$r->id_program,
            'kegiatan' => 'k'.$r->id_kegiatan,
            'sub_kegiatan' => 's'.$r->id_unit.'-'.$r->id_sub_kegiatan,
            'rekening' => 'r'.$r->id_unit.'-'.$r->id_sub_kegiatan.'-'.$r->id_akun,
        };
    }

    /** Kunci baris dari spd_rincian (dengan s_unit, s_sub dari sub_keg_bl rujukan). */
    public static function kunciRincian(string $level, object $r, int $idUnit): string
    {
        if (($r->level ?? null) === 'pembiayaan') {
            return 'b'.$r->id_akun;
        }

        return match ($level) {
            'unit' => 'u',
            'program' => 'p'.$r->id_program,
            'kegiatan' => 'k'.$r->id_kegiatan,
            'sub_kegiatan' => 's'.$r->s_unit.'-'.$r->s_sub,
            'rekening' => 'r'.$r->s_unit.'-'.$r->s_sub.'-'.$r->id_akun,
        };
    }

    /** Kode, nama, rujukan & konteks hierarki baris pada level. */
    private static function identitas(string $level, object $r): array
    {
        $program = $r->kode_program.' '.$r->nama_program;
        $kegiatan = $r->kode_kegiatan.' '.$r->nama_kegiatan;
        $sub = $r->kode_lengkap.' '.$r->nama_sub_kegiatan;

        return match ($level) {
            'unit' => ['kode' => $r->kode_unit, 'nama' => $r->nama_unit],
            'program' => ['kode' => $r->kode_program, 'nama' => $r->nama_program, 'id_program' => $r->id_program],
            'kegiatan' => ['kode' => $r->kode_kegiatan, 'nama' => $r->nama_kegiatan, 'id_program' => $r->id_program, 'id_kegiatan' => $r->id_kegiatan,
                'grup' => [$program]],
            'sub_kegiatan' => ['kode' => $r->kode_lengkap, 'nama' => $r->nama_sub_kegiatan, 'id_program' => $r->id_program, 'id_kegiatan' => $r->id_kegiatan,
                'ref_sub_keg_bl' => $r->id_sub_keg_bl, 'grup' => [$program, $kegiatan], 'urut' => $r->kode_lengkap.'|'.$r->kode_unit],
            'rekening' => ['kode' => $r->kode_akun, 'nama' => $r->nama_akun, 'id_program' => $r->id_program, 'id_kegiatan' => $r->id_kegiatan,
                'ref_sub_keg_bl' => $r->id_sub_keg_bl, 'id_akun' => $r->id_akun, 'grup' => [$program, $kegiatan, $sub], 'urut' => $r->kode_lengkap.'|'.$r->kode_unit],
        };
    }

    private static function pesanBatas(array $b, string $sumber = 'RAK'): ?string
    {
        $sumber = $b['sumber_kas'] ?? $sumber;
        $rp = fn ($v) => 'Rp '.number_format((float) $v, 2, ',', '.');
        $kumulatif = bcadd($b['akumulasi'], $b['nilai'], 2);
        if (bccomp($kumulatif, $b['anggaran'], 2) > 0) {
            return sprintf('%s %s: SPD kumulatif %s melebihi anggaran DPA %s.', $b['kode'], $b['nama'], $rp($kumulatif), $rp($b['anggaran']));
        }
        if (bccomp($kumulatif, $b['rak'], 2) > 0) {
            return sprintf('%s %s: SPD kumulatif %s melebihi anggaran kas (%s) kumulatif s.d. akhir periode %s.', $b['kode'], $b['nama'], $rp($kumulatif), $sumber, $rp($b['rak']));
        }

        return null;
    }

    private static function min(string $a, string $b): string
    {
        return bccomp($a, $b, 2) <= 0 ? $a : $b;
    }

    private static function maks0(string $a): string
    {
        return bccomp($a, '0', 2) < 0 ? '0.00' : $a;
    }
}
