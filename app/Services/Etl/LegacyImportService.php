<?php

namespace App\Services\Etl;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ETL satu kali: database lama (koneksi 'legacy', salinan sebelum rebuild) -> skema ERD Terpadu v2.
 *
 * Keputusan (14-12-2026):
 *  - hanya satu tahun anggaran (default 2026); data lama tahun lain tidak lengkap
 *  - jadwal baru tahap MURNI "APBD Murni {tahun} (impor SIPD)", status dikunci; sub kegiatan & RKA berstatus dikunci
 *  - rka_kelompok 2 tingkat: subtitle [#] > paket/keterangan [-]
 *  - kepala SKPD diimpor sebagai pegawai + pejabat PA
 *
 * Catatan penting struktur lama: akun.id dan data_unit.id berisi NULL; kunci yang dipakai adalah
 * kunci alami SIPD (kode_akun, id_skpd, kode_dana, kode_sbl).
 *
 * Hanya MEMBACA koneksi legacy. Semua penulisan dalam satu transaksi: gagal = tidak ada yang tersimpan.
 */
class LegacyImportService
{
    private ConnectionInterface $L;

    private int $tahun;

    private string $now;

    /** @var array<int, string> peringatan untuk laporan */
    private array $peringatan = [];

    /** @var array<string, array<string, int>> level nomenklatur => kode => id baru */
    private array $nomenklatur = [];

    /** @var array<int, string> id sub_kegiatan lama => kode */
    private array $kodeSubKegLama = [];

    /** @var array<int, string> id bidang_urusan lama => kode */
    private array $kodeBidangLama = [];

    /** @var array<string, int> */
    private array $akun = [];

    /** @var array<string, int> kode_dana => id baru */
    private array $dana = [];

    /** @var array<int, string> id_dana lama => kode_dana */
    private array $kodeDanaById = [];

    /** @var array<string, int> lower(nama) => id */
    private array $satuan = [];

    /** @var array<int, int> id_skpd lama => id unit baru */
    private array $unit = [];

    /** @var array<string, int> */
    private array $wilayah = [];

    /** @var array<string, int> kode_sbl => id sub_keg_bl baru */
    private array $sbl = [];

    /** @var array<string, int> "idSbl|idDana" => id sub_keg_bl_sumberdana */
    private array $sblDana = [];

    private int $jadwalId;

    /** @var callable(string): void */
    private $info;

    /**
     * @param  callable(string): void  $info  penerima pesan progres
     * @return array{laporan: array<int, array{0: string, 1: string, 2: string, 3: string}>, peringatan: array<int, string>}
     */
    public function jalankan(int $tahun, bool $dryRun, callable $info): array
    {
        $this->tahun = $tahun;
        $this->info = $info;
        $this->now = now()->toDateTimeString();
        $this->L = DB::connection('legacy');

        $this->periksaPrasyarat();

        DB::beginTransaction();
        try {
            $this->langkah('Nomenklatur (urusan s.d. sub kegiatan)', fn () => $this->impNomenklatur());
            $this->langkah('Akun', fn () => $this->impAkun());
            $this->langkah('Sumber dana', fn () => $this->impSumberDana());
            $this->langkah('Satuan', fn () => $this->muatSatuan());
            $this->langkah('Unit, bidang urusan & kepala SKPD', fn () => $this->impUnit());
            $this->langkah('Wilayah', fn () => $this->impWilayah());
            $this->langkah('Jadwal', fn () => $this->buatJadwal());
            $this->langkah('Sub kegiatan BL', fn () => $this->impSubKegBl());
            $this->langkah('Indikator & lokasi', fn () => $this->impIndikatorLokasi());
            $this->langkah('Sumber dana sub kegiatan', fn () => $this->impSumberDanaSubKeg());
            $this->langkah('RKA belanja (kelompok, rincian, koefisien)', fn () => $this->impRka());
            $this->langkah('RKA pendapatan & pembiayaan', fn () => $this->impPendapatanPembiayaan());

            $laporan = $this->verifikasi();

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return ['laporan' => $laporan, 'peringatan' => $this->peringatan];
    }

    // ------------------------------------------------------------------ prasyarat

    private function periksaPrasyarat(): void
    {
        $this->L->getPdo(); // gagal cepat bila koneksi legacy tidak tersedia

        if (! $this->L->table('data_sub_keg_bl')->where('tahun_anggaran', $this->tahun)->exists()) {
            throw new RuntimeException("Database legacy tidak berisi data_sub_keg_bl tahun {$this->tahun}.");
        }
        if (DB::table('urusan')->exists() || DB::table('unit')->where('tahun_anggaran', $this->tahun)->exists()) {
            throw new RuntimeException('Tabel tujuan sudah berisi data. ETL hanya untuk database baru: jalankan "php artisan migrate:fresh --seed" lebih dulu.');
        }
        foreach (['tahap' => ['kode', 'MURNI'], 'jabatan' => ['kode', 'PA']] as $tabel => [$kol, $nilai]) {
            if (! DB::table($tabel)->where($kol, $nilai)->exists()) {
                throw new RuntimeException("Data referensi {$tabel}.{$nilai} belum ada. Jalankan \"php artisan db:seed\" lebih dulu.");
            }
        }
    }

    private function langkah(string $nama, callable $fn): void
    {
        $mulai = microtime(true);
        $fn();
        ($this->info)(sprintf('  ✓ %s (%.1f dtk)', $nama, microtime(true) - $mulai));
    }

    // ------------------------------------------------------------------ nomenklatur

    private function impNomenklatur(): void
    {
        // [tabel lama, kolom kode, kolom nama, kolom FK induk lama, level induk, simpulkan masa berlaku?]
        $level = [
            'urusan' => ['urusan', 'kode_urusan', 'nama_urusan', null, null, false],
            'bidang_urusan' => ['bidang_urusan', 'kode_bidang_urusan', 'nama_bidang_urusan', 'id_urusan', 'urusan', false],
            'program' => ['program', 'kode_program', 'nama_program', 'id_bidang_urusan', 'bidang_urusan', true],
            'kegiatan' => ['kegiatan', 'kode_kegiatan', 'nama_kegiatan', 'id_program', 'program', true],
            'sub_kegiatan' => ['sub_kegiatan', 'kode_sub_kegiatan', 'nama_sub_kegiatan', 'id_kegiatan', 'kegiatan', true],
        ];
        $fkBaru = ['bidang_urusan' => 'id_urusan', 'program' => 'id_bidang_urusan', 'kegiatan' => 'id_program', 'sub_kegiatan' => 'id_kegiatan'];
        $kodeLama = []; // level => id lama => kode

        foreach ($level as $tabel => [$tLama, $kKode, $kNama, $kInduk, $lvInduk, $simpulkan]) {
            $rows = $this->L->table($tLama)->orderBy('id')->get();
            $tglTerbaru = $rows->max(fn ($r) => substr((string) $r->created_at, 0, 10));

            // Satu baris per kode. Data lama = 2 kali impor SIPD (set lengkap per tahun) dengan baris kembar.
            $perKode = [];
            foreach ($rows as $r) {
                $kode = trim((string) $r->{$kKode});
                $kodeLama[$tabel][$r->id] = $kode;
                $diTerbaru = substr((string) $r->created_at, 0, 10) === $tglTerbaru;
                $p = $perKode[$kode] ?? ['row' => $r, 'lama' => false, 'baru' => false];
                $p['lama'] = $p['lama'] || ! $diTerbaru;
                $p['baru'] = $p['baru'] || $diTerbaru;
                if ($diTerbaru || ! $p['baru']) {
                    $p['row'] = $r; // utamakan baris dari impor terbaru
                }
                $perKode[$kode] = $p;
            }

            $insert = [];
            foreach ($perKode as $kode => $p) {
                $r = $p['row'];
                $data = [
                    $kKode => $kode,
                    $kNama => $this->buangKode((string) $r->{$kNama}, $kode),
                    'active' => $simpulkan ? $p['baru'] : true,
                    'berlaku_dari' => $p['lama'] ? $this->tahun - 1 : $this->tahun,
                    'berlaku_sampai' => ($simpulkan && ! $p['baru']) ? $this->tahun - 1 : null,
                    'created_at' => $this->now,
                    'updated_at' => $this->now,
                ];
                if ($tabel === 'sub_kegiatan') {
                    $data['kode_lengkap'] = $kode;
                    $data['kode_sub_kegiatan'] = substr($kode, strrpos($kode, '.') + 1);
                }
                if ($kInduk !== null) {
                    $kodeInduk = $kodeLama[$lvInduk][$r->{$kInduk}] ?? null;
                    $idInduk = $kodeInduk !== null ? ($this->nomenklatur[$lvInduk][$kodeInduk] ?? null) : null;
                    if ($idInduk === null) {
                        $this->peringatan[] = "{$tabel} {$kode}: induk tidak ditemukan, dilewati.";

                        continue;
                    }
                    $data[$fkBaru[$tabel]] = $idInduk;
                }
                $insert[] = $data;
            }

            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table($tabel)->insert($chunk);
            }
            $kolomKode = $tabel === 'sub_kegiatan' ? 'kode_lengkap' : $kKode;
            $this->nomenklatur[$tabel] = DB::table($tabel)->pluck('id', $kolomKode)->all();
        }

        $this->kodeSubKegLama = $kodeLama['sub_kegiatan'];
        $this->kodeBidangLama = $kodeLama['bidang_urusan'];

        self::selaraskanMasaBerlaku();
    }

    /**
     * Masa berlaku induk harus mencakup semua anaknya (aturan NomenklaturService). Urusan hanya ada di impor
     * terbaru sehingga tersimpulkan mulai TA berjalan, padahal bidangnya sudah ada sejak tahun sebelumnya.
     * Diperlebar dari bawah ke atas: berlaku_dari = MIN anak; berlaku_sampai = NULL bila ada anak yang masih berlaku.
     */
    public static function selaraskanMasaBerlaku(): void
    {
        foreach ([['kegiatan', 'sub_kegiatan', 'id_kegiatan'], ['program', 'kegiatan', 'id_program'],
            ['bidang_urusan', 'program', 'id_bidang_urusan'], ['urusan', 'bidang_urusan', 'id_urusan']] as [$induk, $anak, $fk]) {
            DB::statement("
                UPDATE $induk i
                JOIN (SELECT $fk AS id, MIN(berlaku_dari) AS dari,
                             MAX(berlaku_sampai IS NULL) AS terbuka, MAX(berlaku_sampai) AS sampai
                      FROM $anak GROUP BY $fk) a ON a.id = i.id
                SET i.berlaku_dari = LEAST(i.berlaku_dari, a.dari),
                    i.berlaku_sampai = CASE WHEN i.berlaku_sampai IS NULL OR a.terbuka = 1 THEN NULL
                                            ELSE GREATEST(i.berlaku_sampai, a.sampai) END
            ");
        }
    }

    // ------------------------------------------------------------------ akun

    private function impAkun(): void
    {
        $rows = $this->L->table('akun')->where('tahun_anggaran', $this->tahun)->get()
            ->unique(fn ($r) => trim((string) $r->kode_akun))
            ->sortBy(fn ($r) => substr_count(trim((string) $r->kode_akun), '.'));

        $flag = [
            'is_bagi_hasil' => 'is_bagi_hasil', 'is_bankeu_khusus' => 'is_bankeu_khusus', 'is_bankeu_umum' => 'is_bankeu_umum',
            'is_barjas' => 'is_barjas', 'is_bos' => 'is_bos', 'is_btt' => 'is_btt', 'is_bunga' => 'is_bunga',
            'is_gaji_asn' => 'is_gaji_asn', 'is_hibah_barang' => 'is_hibah_brg', 'is_hibah_uang' => 'is_hibah_uang',
            'is_modal_tanah' => 'is_modal_tanah', 'is_sosial_barang' => 'is_sosial_brg', 'is_sosial_uang' => 'is_sosial_uang',
            'is_subsidi' => 'is_subsidi',
        ];
        $jenis = ['4' => 'pendapatan', '5' => 'belanja', '6' => 'pembiayaan'];
        $tanpaInduk = 0;

        // per level agar induk sudah punya id
        foreach ($rows->groupBy(fn ($r) => substr_count(trim((string) $r->kode_akun), '.')) as $grup) {
            $insert = [];
            foreach ($grup as $r) {
                $kode = trim((string) $r->kode_akun);
                $pos = strrpos($kode, '.');
                $idInduk = $pos === false ? null : ($this->akun[substr($kode, 0, $pos)] ?? null);
                if ($pos !== false && $idInduk === null) {
                    $tanpaInduk++;
                }
                $data = [
                    'id_induk' => $idInduk,
                    'tahun_anggaran' => $this->tahun,
                    'kode_akun' => $kode,
                    'nama_akun' => $this->buangKode((string) $r->nama_akun, $kode),
                    'level' => substr_count($kode, '.') + 1,
                    'jenis_akun' => $jenis[$kode[0]] ?? null,
                    'active' => (bool) $r->active,
                    'created_at' => $this->now,
                    'updated_at' => $this->now,
                ];
                foreach ($flag as $baru => $lama) {
                    $data[$baru] = (bool) $r->{$lama};
                }
                $insert[] = $data;
            }
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('akun')->insert($chunk);
            }
            $this->akun = DB::table('akun')->where('tahun_anggaran', $this->tahun)->pluck('id', 'kode_akun')->all();
        }

        if ($tanpaInduk > 0) {
            $this->peringatan[] = "akun: {$tanpaInduk} akun tidak menemukan induk berdasarkan kodenya (id_induk dikosongkan).";
        }
    }

    // ------------------------------------------------------------------ sumber dana

    private function impSumberDana(): void
    {
        $insert = [];
        foreach ($this->L->table('sumber_dana')->orderBy('id')->get() as $r) {
            $kode = trim((string) $r->kode_dana);
            $this->kodeDanaById[(int) $r->id_dana] = $kode;
            if ($kode === '' || isset($insert[$kode])) {
                continue; // kode kembar di data lama digabung
            }
            $insert[$kode] = [
                'tahun_anggaran' => $this->tahun,
                'kode_dana' => $kode,
                'nama_dana' => trim((string) $r->nama_dana),
                'sumber_dana' => mb_substr(trim((string) $r->sumber_dana), 0, 100) ?: null,
                'active' => true,
                'created_at' => $this->now,
                'updated_at' => $this->now,
            ];
        }
        foreach (array_chunk(array_values($insert), 500) as $chunk) {
            DB::table('sumber_dana')->insert($chunk);
        }
        $this->dana = DB::table('sumber_dana')->where('tahun_anggaran', $this->tahun)->pluck('id', 'kode_dana')->all();
    }

    /** Resolusi sumber dana: kode lebih dulu, lalu id_dana lama; yang tidak dikenal dibuat. */
    private function idDana(?string $kode, $idDanaLama, ?string $nama): int
    {
        $kode = trim((string) $kode);
        if ($kode === '') {
            $kode = $this->kodeDanaById[(int) $idDanaLama] ?? '';
        }
        if ($kode === '') {
            $kode = '-';
            $nama = 'Belum ditentukan (impor)';
        }
        if (! isset($this->dana[$kode])) {
            $this->dana[$kode] = DB::table('sumber_dana')->insertGetId([
                'tahun_anggaran' => $this->tahun, 'kode_dana' => $kode,
                'nama_dana' => trim((string) $nama) ?: "Sumber dana {$kode}", 'active' => true,
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);
            $this->peringatan[] = "sumber_dana {$kode}: tidak ada di master lama, dibuat dari data rincian (\"".trim((string) $nama).'").';
        }

        return $this->dana[$kode];
    }

    // ------------------------------------------------------------------ satuan

    private function muatSatuan(): void
    {
        foreach (DB::table('satuan')->get(['id', 'nama_satuan']) as $s) {
            $this->satuan[mb_strtolower(trim($s->nama_satuan))] = $s->id;
        }
    }

    private function idSatuan(?string $nama): ?int
    {
        $nama = mb_substr(trim((string) $nama), 0, 100);
        if ($nama === '') {
            return null;
        }
        $kunci = mb_strtolower($nama);
        if (! isset($this->satuan[$kunci])) {
            $this->satuan[$kunci] = DB::table('satuan')->insertGetId([
                'nama_satuan' => $nama, 'created_at' => $this->now, 'updated_at' => $this->now,
            ]);
        }

        return $this->satuan[$kunci];
    }

    // ------------------------------------------------------------------ unit & kepala

    private function impUnit(): void
    {
        $rows = $this->L->table('data_unit')->where('tahun_anggaran', $this->tahun)->orderBy('kode_skpd')->get();

        foreach ($rows as $r) {
            $this->unit[(int) $r->id_skpd] = DB::table('unit')->insertGetId([
                'tahun_anggaran' => $this->tahun,
                'kode_unit' => trim((string) $r->kode_skpd),
                'nama_unit' => trim((string) $r->nama_skpd),
                'posisi' => $r->posisi ?: null,
                'status' => $r->status ?: null,
                'active' => (bool) $r->active,
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);
        }

        $jabatanPa = DB::table('jabatan')->where('kode', 'PA')->value('id');
        $panggol = DB::table('pangkat_golongan')->pluck('id', 'kode_panggol')->all();
        $tanpaPangkat = 0;

        foreach ($rows as $r) {
            $idUnit = $this->unit[(int) $r->id_skpd];

            // sub unit: induk berbeda dari dirinya sendiri
            if ((int) $r->idinduk > 0 && (int) $r->idinduk !== (int) $r->id_skpd && isset($this->unit[(int) $r->idinduk])) {
                DB::table('unit')->where('id', $idUnit)->update(['id_induk' => $this->unit[(int) $r->idinduk]]);
            }

            foreach ([1, 2, 3] as $lv) {
                $kode = $this->kodeBidangLama[(int) $r->{"bidur_{$lv}"}] ?? null;
                if ($kode !== null && isset($this->nomenklatur['bidang_urusan'][$kode])) {
                    DB::table('unit_bidang_urusan')->insertOrIgnore([
                        'id_unit' => $idUnit, 'id_bidang_urusan' => $this->nomenklatur['bidang_urusan'][$kode],
                        'tahun_anggaran' => $this->tahun, 'level' => $lv,
                        'created_at' => $this->now, 'updated_at' => $this->now,
                    ]);
                }
            }

            $nama = trim((string) $r->namakepala);
            if ($nama === '') {
                $this->peringatan[] = "unit {$r->kode_skpd}: nama kepala kosong, pejabat PA tidak dibuat.";

                continue;
            }
            $nip = preg_replace('/\s+/', '', (string) $r->nipkepala) ?: null;
            $idPanggol = null;
            if (preg_match('/\b(IV|III|II|I)\s*\/\s*([a-e])\b/i', (string) $r->pangkatkepala, $m)) {
                $idPanggol = $panggol[strtoupper($m[1]).'/'.strtolower($m[2])] ?? null;
            }
            if ($idPanggol === null) {
                $tanpaPangkat++;
            }

            $idProfil = $nip !== null ? DB::table('pegawai_profil')->where('nip', $nip)->value('id') : null;
            $idProfil ??= DB::table('pegawai_profil')->insertGetId([
                'id_pangkat_golongan' => $idPanggol, 'nip' => $nip, 'nama' => $nama,
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);
            $idPegawai = DB::table('pegawai')->insertGetId([
                'id_pegawai_profil' => $idProfil, 'id_unit' => $idUnit, 'id_jabatan' => $jabatanPa,
                'tahun_anggaran' => $this->tahun, 'status' => 'aktif',
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);
            DB::table('unit_pejabat')->insert([
                'id_unit' => $idUnit, 'id_pegawai' => $idPegawai, 'id_jabatan' => $jabatanPa,
                'tahun_anggaran' => $this->tahun, 'berlaku_mulai' => "{$this->tahun}-01-01", 'status' => 'aktif',
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);
        }

        if ($tanpaPangkat > 0) {
            $this->peringatan[] = "pegawai: {$tanpaPangkat} kepala SKPD pangkatnya tidak terbaca dari teks lama (dikosongkan, lengkapi lewat menu Pegawai).";
        }
    }

    // ------------------------------------------------------------------ wilayah

    private function impWilayah(): void
    {
        $rows = $this->L->table('data_lokasi_sub_keg')->where('tahun_anggaran', $this->tahun)->get();

        foreach ($rows as $r) {
            $this->idWilayah($r);
        }
    }

    /** Wilayah terdalam dari baris lokasi lama (daerah > distrik > kampung); dibuat bila belum ada. */
    private function idWilayah(object $r): ?int
    {
        $tingkat = [
            ['d', 'daerah', $r->idkabkota, $r->daerahteks],
            ['c', 'distrik', $r->idcamat, $r->camatteks],
            ['l', 'kampung', $r->idlurah, $r->lurahteks],
        ];
        $induk = null;
        foreach ($tingkat as [$prefix, $jenis, $id, $nama]) {
            $nama = trim((string) $nama);
            if ((int) $id <= 0 || $nama === '') {
                break;
            }
            $kunci = $prefix.(int) $id;
            $this->wilayah[$kunci] ??= DB::table('wilayah')->insertGetId([
                'id_induk' => $induk, 'jenis' => $jenis, 'kode_wilayah' => (string) (int) $id, 'nama_wilayah' => $nama,
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);
            $induk = $this->wilayah[$kunci];
        }

        return $induk;
    }

    // ------------------------------------------------------------------ jadwal

    private function buatJadwal(): void
    {
        $this->jadwalId = DB::table('jadwal')->insertGetId([
            'id_tahap' => DB::table('tahap')->where('kode', 'MURNI')->value('id'),
            'tahun_anggaran' => $this->tahun,
            'nama_jadwal' => "APBD Murni {$this->tahun} (impor SIPD)",
            'metode_penyusunan' => 'impor_sipd',
            'waktu_mulai' => "{$this->tahun}-01-01 00:00:00",
            'waktu_selesai' => "{$this->tahun}-12-31 23:59:59",
            'status' => 'dikunci',
            'allow_sub_kegiatan' => false,
            'allow_rincian_belanja' => false,
            'allow_rak' => false,
            'is_dpa_aktif' => false, // diaktifkan saat DPA disahkan
            'created_at' => $this->now, 'updated_at' => $this->now,
        ]);
    }

    // ------------------------------------------------------------------ sub kegiatan BL

    private function impSubKegBl(): void
    {
        $bulan = fn ($v) => ((int) $v >= 1 && (int) $v <= 12) ? (int) $v : null;
        $insert = [];
        $bulanTidakValid = 0;

        foreach ($this->L->table('data_sub_keg_bl')->where('tahun_anggaran', $this->tahun)->orderBy('id')->get() as $r) {
            $idUnit = $this->unit[(int) $r->id_sub_skpd] ?? null;
            $kodeSub = $this->kodeSubKegLama[(int) $r->id_sub_giat] ?? null;
            $idSub = $kodeSub !== null ? ($this->nomenklatur['sub_kegiatan'][$kodeSub] ?? null) : null;
            if ($idUnit === null || $idSub === null) {
                $this->peringatan[] = "sub_keg_bl {$r->kode_sbl}: unit/sub kegiatan tidak ditemukan, dilewati.";

                continue;
            }
            $mulai = $bulan($r->waktu_awal);
            $selesai = $bulan($r->waktu_akhir);
            if ($mulai === null || $selesai === null || $mulai > $selesai) {
                $bulanTidakValid++;
                $mulai = $selesai = null;
            }
            $insert[] = [
                'id_jadwal' => $this->jadwalId,
                'tahun_anggaran' => $this->tahun,
                'id_unit' => $idUnit,
                'id_sub_kegiatan' => $idSub,
                'waktu_pelaksanaan_start' => $mulai,
                'waktu_pelaksanaan_finish' => $selesai,
                'pagu_indikatif' => (float) $r->pagu,
                'pagu_rincian' => (float) $r->pagu,
                'pagu_tahun_lalu' => (float) $r->pagu_n_lalu,
                'pagu_tahun_depan' => (float) $r->pagu_n_depan,
                'pagu_2tahun_depan' => 0,
                'kode_bl' => $r->kode_bl,
                'kode_sub_bl' => $r->kode_sbl,
                'status' => 'dikunci',
                'active' => (bool) $r->active,
                'created_at' => $this->now, 'updated_at' => $this->now,
            ];
        }
        foreach (array_chunk($insert, 500) as $chunk) {
            DB::table('sub_keg_bl')->insert($chunk);
        }
        $this->sbl = DB::table('sub_keg_bl')->where('id_jadwal', $this->jadwalId)->pluck('id', 'kode_sub_bl')->all();

        if ($bulanTidakValid > 0) {
            $this->peringatan[] = "sub_keg_bl: {$bulanTidakValid} baris bulan pelaksanaan di luar 1-12 atau terbalik (dikosongkan).";
        }
    }

    private function impIndikatorLokasi(): void
    {
        $sumber = [
            ['data_sub_keg_indikator', 'keluaran_subkegiatan', 'outputteks', 'targetoutput', 'satuanoutput'],
            ['data_capaian_prog_sub_keg', 'capaian_program', 'capaianteks', 'targetcapaian', 'satuancapaian'],
            ['data_output_giat_sub_keg', 'keluaran_kegiatan', 'outputteks', 'targetoutput', 'satuanoutput'],
        ];
        foreach ($sumber as [$tabel, $jenis, $kUraian, $kTarget, $kSatuan]) {
            $insert = [];
            foreach ($this->L->table($tabel)->where('tahun_anggaran', $this->tahun)->get() as $r) {
                $idSbl = $this->sbl[$r->kode_sbl] ?? null;
                $uraian = trim((string) $r->{$kUraian});
                if ($idSbl === null || $uraian === '') {
                    continue;
                }
                $insert[] = [
                    'id_sub_keg_bl' => $idSbl, 'jenis' => $jenis, 'uraian' => $uraian,
                    'id_satuan' => $this->idSatuan($r->{$kSatuan}),
                    'target' => mb_substr(trim((string) $r->{$kTarget}), 0, 100) ?: null,
                    'created_at' => $this->now, 'updated_at' => $this->now,
                ];
            }
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('sub_keg_bl_indikator')->insert($chunk);
            }
        }

        $insert = [];
        foreach ($this->L->table('data_lokasi_sub_keg')->where('tahun_anggaran', $this->tahun)->get() as $r) {
            $idSbl = $this->sbl[$r->kode_sbl] ?? null;
            $idWil = $this->idWilayah($r);
            if ($idSbl !== null && $idWil !== null) {
                $insert["{$idSbl}|{$idWil}"] = [
                    'id_sub_keg_bl' => $idSbl, 'id_wilayah' => $idWil,
                    'created_at' => $this->now, 'updated_at' => $this->now,
                ];
            }
        }
        foreach (array_chunk(array_values($insert), 500) as $chunk) {
            DB::table('sub_keg_bl_lokasi')->insert($chunk);
        }
    }

    /**
     * Nominal = SUM rincian RKA per (sub kegiatan, sumber dana), agar SUM nominal = pagu.
     * pagudana lama tidak dipakai: 339 baris tidak sesuai dengan rinciannya (umumnya 0).
     */
    private function impSumberDanaSubKeg(): void
    {
        $nominal = [];
        $rka = $this->L->table('data_rka')->where('tahun_anggaran', $this->tahun)
            ->selectRaw('kode_sbl, kode_dana, id_dana, MAX(nama_dana) nama_dana, SUM(rincian) total')
            ->groupBy('kode_sbl', 'kode_dana', 'id_dana')->get();
        foreach ($rka as $r) {
            if (! isset($this->sbl[$r->kode_sbl])) {
                continue;
            }
            $k = $this->sbl[$r->kode_sbl].'|'.$this->idDana($r->kode_dana, $r->id_dana, $r->nama_dana);
            $nominal[$k] = ($nominal[$k] ?? 0) + (float) $r->total;
        }
        foreach ($this->L->table('data_dana_sub_keg')->where('tahun_anggaran', $this->tahun)->get() as $r) {
            if (isset($this->sbl[$r->kode_sbl])) {
                $k = $this->sbl[$r->kode_sbl].'|'.$this->idDana($r->kodedana, $r->iddana, $r->namadana);
                $nominal[$k] ??= 0;
            }
        }
        foreach ($nominal as $k => $nilai) {
            [$idSbl, $idDana] = explode('|', $k);
            $this->sblDana[$k] = DB::table('sub_keg_bl_sumberdana')->insertGetId([
                'id_sub_keg_bl' => (int) $idSbl, 'id_sumber_dana' => (int) $idDana, 'nominal' => round($nilai, 2),
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);
        }
    }

    // ------------------------------------------------------------------ RKA

    private function impRka(): void
    {
        $rows = $this->L->table('data_rka')->where('tahun_anggaran', $this->tahun)
            ->orderBy('kode_sbl')->orderBy('id')->get();

        $kelompok = [];   // kunci => id
        $urutanKel = [];  // idSbl / idInduk => urutan terakhir
        $urutanRinci = []; // idKelompok => urutan terakhir
        $koef = [];
        $akunHilang = 0;

        foreach ($rows as $r) {
            $idSbl = $this->sbl[$r->kode_sbl] ?? null;
            if ($idSbl === null) {
                continue;
            }
            $idAkun = $this->akun[trim((string) $r->kode_akun)] ?? null;
            if ($idAkun === null) {
                $akunHilang++;

                continue;
            }

            $subtitle = $this->buangPenanda((string) $r->subs_bl_teks, '[#]') ?: '(tanpa subtitle)';
            $ket = $this->buangPenanda((string) $r->ket_bl_teks, '[-]') ?: '(tanpa keterangan)';

            $kSub = "{$idSbl}|{$subtitle}";
            if (! isset($kelompok[$kSub])) {
                $kelompok[$kSub] = DB::table('rka_kelompok')->insertGetId([
                    'id_sub_keg_bl' => $idSbl, 'id_induk' => null, 'tipe' => 'subtitle',
                    'urutan' => $urutanKel["s{$idSbl}"] = ($urutanKel["s{$idSbl}"] ?? 0) + 1,
                    'uraian' => $subtitle, 'created_at' => $this->now, 'updated_at' => $this->now,
                ]);
            }
            $idSub = $kelompok[$kSub];
            $kKet = "{$kSub}|{$ket}";
            if (! isset($kelompok[$kKet])) {
                $kelompok[$kKet] = DB::table('rka_kelompok')->insertGetId([
                    'id_sub_keg_bl' => $idSbl, 'id_induk' => $idSub, 'tipe' => 'paket',
                    'urutan' => $urutanKel["k{$idSub}"] = ($urutanKel["k{$idSub}"] ?? 0) + 1,
                    'uraian' => $ket, 'created_at' => $this->now, 'updated_at' => $this->now,
                ]);
            }
            $idKel = $kelompok[$kKet];

            $idDana = $this->idDana($r->kode_dana, $r->id_dana, $r->nama_dana);
            $sat1 = trim((string) $r->sat1);
            $idRincian = DB::table('rka_rincian')->insertGetId([
                'id_kelompok' => $idKel,
                'id_akun' => $idAkun,
                'id_standar_harga' => null, // data_ssh lama kosong
                'id_sumberdana_subkeg' => $this->sblDana["{$idSbl}|{$idDana}"],
                'id_satuan' => $this->idSatuan($sat1 !== '' ? $sat1 : 'Paket'),
                'nama_komponen' => trim((string) $r->nama_komponen),
                'spesifikasi_komponen' => trim((string) $r->spek_komponen) ?: null,
                'volume_total' => (float) $r->volume,
                'harga_satuan' => (float) $r->harga_satuan,
                'ppn_persen' => (float) $r->pajak, // kolom pajak lama = persen PPN
                'total_harga' => (float) $r->rincian, // sudah termasuk PPN
                'urutan' => $urutanRinci[$idKel] = ($urutanRinci[$idKel] ?? 0) + 1,
                'is_aktif' => (bool) $r->active,
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);

            // Koefisien: kandidat = slot berisi (satuan atau volume terisi) sesuai urutan; jumlah yang dipakai =
            // banyaknya bagian teks "a Sat x b Sat x c". Pola data lama: sisa satuan di slot tak terpakai
            // ("630 Kotak", sat2 = "Tahun"), slot berlubang ("999 Kotak x 5 Bulan" = slot 1 & 3),
            // dan volume 0 yang memang dipakai ("0 Orang x 60").
            $kandidat = [];
            foreach ([1, 2, 3, 4] as $i) {
                $vol = (float) $r->{"volum{$i}"};
                $sat = trim((string) $r->{"sat{$i}"});
                if ($sat !== '' || $vol != 0.0) {
                    $kandidat[] = [$vol, $sat];
                }
            }
            $teks = trim((string) $r->koefisien);
            if ($teks !== '') {
                $kandidat = array_slice($kandidat, 0, count(explode(' x ', $teks)));
            }
            $urut = 0;
            foreach ($kandidat as [$vol, $sat]) {
                $koef[] = [
                    'id_rincian' => $idRincian, 'urutan' => ++$urut, 'volume' => $vol,
                    'id_satuan' => $this->idSatuan($sat !== '' ? $sat : ($sat1 !== '' ? $sat1 : 'Paket')),
                    'created_at' => $this->now, 'updated_at' => $this->now,
                ];
            }
            if (count($koef) >= 1000) {
                DB::table('rka_koefisien')->insert($koef);
                $koef = [];
            }
        }
        if ($koef) {
            DB::table('rka_koefisien')->insert($koef);
        }

        // garis versi: baris pertama -> akar = dirinya sendiri
        DB::table('rka_rincian')->whereNull('id_rincian_akar')->update(['id_rincian_akar' => DB::raw('id')]);

        if ($akunHilang > 0) {
            $this->peringatan[] = "rka_rincian: {$akunHilang} rincian dilewati karena kode akunnya tidak ada.";
        }
    }

    private function impPendapatanPembiayaan(): void
    {
        foreach (['data_pendapatan' => 'rka_pendapatan', 'data_pembiayaan' => 'rka_pembiayaan'] as $lama => $baru) {
            foreach ($this->L->table($lama)->where('tahun_anggaran', $this->tahun)->orderBy('id')->get() as $r) {
                $idUnit = $this->unit[(int) $r->id_skpd] ?? null;
                $idAkun = $this->akun[trim((string) $r->kode_akun)] ?? null;
                if ($idUnit === null || $idAkun === null) {
                    $this->peringatan[] = "{$baru}: baris lama id {$r->id} dilewati (unit/akun tidak ditemukan).";

                    continue;
                }
                DB::table($baru)->insert([
                    'id_jadwal' => $this->jadwalId, 'id_unit' => $idUnit, 'id_akun' => $idAkun,
                    'uraian' => trim((string) $r->uraian) ?: '-',
                    'keterangan' => trim((string) $r->keterangan) ?: null,
                    'nilai' => (float) $r->total, 'status' => 'dikunci',
                    'created_at' => $this->now, 'updated_at' => $this->now,
                ]);
            }
        }
    }

    // ------------------------------------------------------------------ verifikasi

    /** @return array<int, array{0: string, 1: string, 2: string, 3: string}> [pemeriksaan, lama, baru, status] */
    private function verifikasi(): array
    {
        $t = $this->tahun;
        $L = fn (string $tabel) => $this->L->table($tabel)->where('tahun_anggaran', $t);
        $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
        $hasil = [];
        $cek = function (string $nama, $lama, $baru, bool $angka = false) use (&$hasil, $rp) {
            $ok = $angka ? abs((float) $lama - (float) $baru) < 0.01 : (string) $lama === (string) $baru;
            $hasil[] = [$nama, $angka ? $rp($lama) : (string) $lama, $angka ? $rp($baru) : (string) $baru, $ok ? 'OK' : 'BEDA'];
        };

        $cek('Jumlah sub kegiatan BL', $L('data_sub_keg_bl')->count(), DB::table('sub_keg_bl')->where('id_jadwal', $this->jadwalId)->count());
        $cek('Total pagu sub kegiatan', $L('data_sub_keg_bl')->sum('pagu'), DB::table('sub_keg_bl')->where('id_jadwal', $this->jadwalId)->sum('pagu_rincian'), true);
        $cek('Jumlah rincian RKA', $L('data_rka')->count(), DB::table('rka_rincian')->count());
        $cek('Total rincian RKA', $L('data_rka')->sum('rincian'), DB::table('rka_rincian')->sum('total_harga'), true);
        $cek('Total pendapatan', $L('data_pendapatan')->sum('total'), DB::table('rka_pendapatan')->sum('nilai'), true);
        $cek('Total pembiayaan', $L('data_pembiayaan')->sum('total'), DB::table('rka_pembiayaan')->sum('nilai'), true);
        $cek('Jumlah unit', $L('data_unit')->count(), DB::table('unit')->where('tahun_anggaran', $t)->count());

        $bedaRincian = DB::selectOne('SELECT COUNT(*) n FROM sub_keg_bl s LEFT JOIN (SELECT k.id_sub_keg_bl, SUM(r.total_harga) t FROM rka_rincian r JOIN rka_kelompok k ON k.id = r.id_kelompok GROUP BY 1) x ON x.id_sub_keg_bl = s.id WHERE ABS(s.pagu_rincian - IFNULL(x.t, 0)) >= 0.01')->n;
        $cek('Sub kegiatan: pagu ≠ SUM rincian', 0, $bedaRincian);
        $bedaDana = DB::selectOne('SELECT COUNT(*) n FROM sub_keg_bl s LEFT JOIN (SELECT id_sub_keg_bl, SUM(nominal) t FROM sub_keg_bl_sumberdana GROUP BY 1) x ON x.id_sub_keg_bl = s.id WHERE ABS(s.pagu_rincian - IFNULL(x.t, 0)) >= 0.01')->n;
        $cek('Sub kegiatan: pagu ≠ SUM sumber dana', 0, $bedaDana);
        $bedaKoef = DB::selectOne('SELECT COUNT(*) n FROM rka_rincian r JOIN (SELECT id_rincian, EXP(SUM(LN(NULLIF(volume, 0)))) p, SUM(volume = 0) nol FROM rka_koefisien GROUP BY 1) k ON k.id_rincian = r.id WHERE ABS(IF(k.nol > 0, 0, k.p) - r.volume_total) > 0.0001 * GREATEST(1, ABS(r.volume_total))')->n;
        $cek('Rincian: perkalian koefisien ≠ volume', 0, $bedaKoef);
        $tanpaKoef = DB::selectOne('SELECT COUNT(*) n FROM rka_rincian r WHERE NOT EXISTS (SELECT 1 FROM rka_koefisien k WHERE k.id_rincian = r.id)')->n;
        $cek('Rincian tanpa koefisien', 0, $tanpaKoef);

        $this->peringatan[] = 'rak_rincian (anggaran kas) tidak ada di data lama: perlu diisi sebelum DPA/SPD (aturan SUM RAK = total rincian).';
        $this->peringatan[] = 'data_mapping_spm_subgiat & data_label_spm hanya berisi tahun '.($t - 1).', tidak diimpor.';

        return $hasil;
    }

    // ------------------------------------------------------------------ util

    /** "1.01 URUSAN ..." -> "URUSAN ..." */
    private function buangKode(string $nama, string $kode): string
    {
        $nama = trim($nama);

        return str_starts_with($nama, $kode.' ') ? trim(substr($nama, strlen($kode) + 1)) : $nama;
    }

    /** "[#] Subtitle" -> "Subtitle" */
    private function buangPenanda(string $teks, string $penanda): string
    {
        $teks = trim($teks);

        return trim(str_starts_with($teks, $penanda) ? substr($teks, strlen($penanda)) : $teks);
    }
}
