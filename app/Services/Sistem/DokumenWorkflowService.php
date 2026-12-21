<?php

namespace App\Services\Sistem;

use App\Exceptions\AturanBisnisException;
use App\Models\Concerns\HasAksesUnit;
use App\Models\Kepegawaian\Pegawai;
use App\Models\Sistem\ApprovalLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalan untuk memindahkan status dokumen (sub_keg_bl, rka_pendapatan, rka_pembiayaan,
 * dpa, spd, spp, spm, sp2d, spj). Aturan transisi ada di config/dokumen_workflow.php.
 *
 * Urutan pemeriksaan: aksi dikenal → permission → akses unit → status asal → alasan → pegawai pelaku
 * → pemisahan tugas → cek tambahan pemanggil. Super-admin dengan bypass kontrol (User::bypassKontrol(), hanya
 * non-production) boleh tanpa pegawai aktif & pemisahan tugas; kontrol yang dilewati dicatat di
 * approval_log.kontrol_dilewati (juga 'pejabat' lewat tandaiDilewati() dari modul SPD/SP2D). Semua di dalam satu transaksi dengan baris dokumen
 * dikunci, lalu status + nomor resmi (bila jatuh tempo) disimpan dan approval_log ditulis.
 *
 *   $workflow->jalankan($spp, 'ajukan');
 *   $workflow->jalankan($spp, 'tolak', $request->alasan);
 *   $workflow->jalankan($spp, 'batal', $alasan, cek: function (Spp $spp) {
 *       if ($spp->spmAktif()->exists()) throw new AturanBisnisException('SPP sudah dibuatkan SPM.');
 *   });
 */
class DokumenWorkflowService
{
    /** @var array<string, true> kontrol yang dilewati pada aksi yang sedang berjalan */
    private array $dilewati = [];

    public function __construct(private readonly PenomoranService $penomoran) {}

    /** Catat kontrol intern yang dilewati (bypass super-admin) untuk log aksi berikutnya pada instance ini. */
    public function tandaiDilewati(string $kontrol): void
    {
        $this->dilewati[$kontrol] = true;
    }

    /**
     * @param  \Closure(Model): void|null  $cek  aturan khusus modul; dijalankan setelah pemeriksaan umum,
     *                                           di dalam transaksi pada dokumen yang sudah dikunci. Boleh
     *                                           mengisi kolom lain (mis. tanggal_otorisasi) lewat forceFill.
     * @return Model dokumen yang sudah diperbarui (instance hasil kunci, bukan $dokumen asal)
     */
    public function jalankan(Model $dokumen, string $aksi, ?string $catatan = null, ?\Closure $cek = null, ?User $user = null): Model
    {
        $user ??= $this->userLogin();
        $aturan = $this->aturan($dokumen, $aksi);
        $this->dilewati = [];

        if ($aturan['dari'] === [null]) {
            throw new \LogicException("Aksi '$aksi' adalah aksi pembuatan: gunakan catatPembuatan().");
        }

        $this->cekPermission($user, $aturan, $aksi);
        $this->cekAksesUnit($user, $dokumen);
        $catatan = $this->cekAlasan($aturan, $catatan);

        return DB::transaction(function () use ($dokumen, $aksi, $aturan, $catatan, $cek, $user) {
            /** @var Model $terkunci */
            $terkunci = $dokumen->newQuery()->whereKey($dokumen->getKey())->lockForUpdate()->firstOrFail();
            $statusDari = $terkunci->status;

            if (! in_array($statusDari, $aturan['dari'], true)) {
                throw new AturanBisnisException(sprintf(
                    'Aksi "%s" tidak dapat dilakukan: status dokumen saat ini "%s" (harus %s).',
                    $aksi,
                    $statusDari,
                    implode(' / ', $aturan['dari']),
                ));
            }

            $pegawai = $this->pegawaiPelaku($user, $this->tahun($terkunci));

            if ($aturan['pisah_tugas'] ?? false) {
                try {
                    $this->cekPemisahanTugas($terkunci, $user, $pegawai);
                } catch (AturanBisnisException $e) {
                    $user->bypassKontrol() ? $this->tandaiDilewati('pisah_tugas') : throw $e;
                }
            }

            if ($cek) {
                $cek($terkunci);
            }

            $terkunci->forceFill(['status' => $aturan['ke']]);
            $this->isiAlasan($terkunci, $aturan, $catatan);
            $this->beriNomor($terkunci, $aturan);
            $terkunci->save();

            $this->tulisLog($terkunci, $aksi, $statusDari, $aturan['ke'], $pegawai, $catatan, $user);

            return $terkunci;
        });
    }

    /**
     * Untuk dokumen yang lahir langsung pada status tertentu (SP2D 'diterbitkan'). Dipanggil oleh service
     * modul DI DALAM transaksi yang sama dengan insert dokumen: cek permission, beri nomor, tulis log.
     */
    public function catatPembuatan(Model $dokumen, string $aksi, ?string $catatan = null, ?User $user = null): Model
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('catatPembuatan() harus dipanggil di dalam DB::transaction bersama insert dokumen.');
        }

        $user ??= $this->userLogin();
        $aturan = $this->aturan($dokumen, $aksi);

        if ($aturan['dari'] !== [null]) {
            throw new \LogicException("Aksi '$aksi' bukan aksi pembuatan: gunakan jalankan().");
        }

        $this->cekPermission($user, $aturan, $aksi);
        $this->cekAksesUnit($user, $dokumen);

        $dokumen->forceFill(['status' => $aturan['ke']]);
        $this->beriNomor($dokumen, $aturan);
        $dokumen->save();

        $pegawai = $this->pegawaiPelaku($user, $this->tahun($dokumen));
        $this->tulisLog($dokumen, $aksi, null, $aturan['ke'], $pegawai, $catatan, $user);

        return $dokumen;
    }

    /** Isi dokumen masih boleh diubah (status ada di status_edit). */
    public function bolehDiubah(Model $dokumen): bool
    {
        return in_array($this->status($dokumen), $this->definisi($dokumen)['status_edit'], true);
    }

    /** Lempar galat bila isi dokumen sudah tidak boleh diubah. Dipakai service modul sebelum update/delete. */
    public function pastikanBolehDiubah(Model $dokumen): void
    {
        if (! $this->bolehDiubah($dokumen)) {
            throw new AturanBisnisException(sprintf('Dokumen berstatus "%s" tidak dapat diubah.', $this->status($dokumen)));
        }
    }

    /**
     * Aksi yang dapat dilakukan user pada dokumen saat ini (untuk menampilkan tombol).
     * Hanya mempertimbangkan status & permission; pemisahan tugas dan cek khusus tetap divalidasi saat dijalankan.
     *
     * @return array<int, string>
     */
    public function aksiTersedia(Model $dokumen, ?User $user = null): array
    {
        $user ??= Auth::user();

        if ($user === null) {
            return [];
        }

        $status = $this->status($dokumen);

        return collect($this->definisi($dokumen)['aksi'])
            ->filter(fn (array $a) => $a['dari'] !== [null]
                && in_array($status, $a['dari'], true)
                && $user->canAny((array) $a['permission']))
            ->keys()
            ->values()
            ->all();
    }

    /** @return array{status_edit: array<int, string>, kolom_alasan: ?string, aksi: array<string, array>} */
    public function definisi(Model|string $dokumen): array
    {
        $tipe = $dokumen instanceof Model ? $dokumen->getMorphClass() : $dokumen;

        return config("dokumen_workflow.$tipe")
            ?? throw new \LogicException("Dokumen '$tipe' tidak terdaftar di config/dokumen_workflow.php.");
    }

    private function aturan(Model $dokumen, string $aksi): array
    {
        return $this->definisi($dokumen)['aksi'][$aksi]
            ?? throw new \LogicException(sprintf("Aksi '%s' tidak dikenal untuk dokumen '%s'.", $aksi, $dokumen->getMorphClass()));
    }

    /** Status dokumen; model yang baru di-create belum memuat nilai default kolom status dari DB. */
    private function status(Model $dokumen): ?string
    {
        if ($dokumen->getAttribute('status') === null && $dokumen->exists) {
            $dokumen->setAttribute('status', $dokumen->newQuery()->whereKey($dokumen->getKey())->value('status'));
            $dokumen->syncOriginalAttribute('status');
        }

        return $dokumen->getAttribute('status');
    }

    /** Tahun anggaran dokumen; rka_pendapatan/rka_pembiayaan tidak menyimpannya sendiri (ikut jadwal). */
    private function tahun(Model $dokumen): int
    {
        return (int) ($dokumen->getAttribute('tahun_anggaran') ?? $dokumen->jadwal?->tahun_anggaran
            ?? throw new \LogicException('Tahun anggaran dokumen tidak diketahui.'));
    }

    private function userLogin(): User
    {
        return Auth::user() ?? throw new AturanBisnisException('Sesi berakhir, silakan masuk kembali.');
    }

    private function cekPermission(User $user, array $aturan, string $aksi): void
    {
        if (! $user->canAny((array) $aturan['permission'])) {
            throw new AturanBisnisException(sprintf('Anda tidak memiliki hak untuk aksi "%s".', $aksi));
        }
    }

    private function cekAksesUnit(User $user, Model $dokumen): void
    {
        if (! in_array(HasAksesUnit::class, class_uses_recursive($dokumen), true)) {
            return;
        }

        $idUnit = $dokumen->getAttribute($dokumen->kolomAksesUnit());

        if (! $user->bolehAksesUnit($idUnit, $this->tahun($dokumen))) {
            throw new AturanBisnisException('Dokumen ini milik unit di luar cakupan akses Anda.');
        }
    }

    private function cekAlasan(array $aturan, ?string $catatan): ?string
    {
        $catatan = filled($catatan) ? trim($catatan) : null;

        if (($aturan['alasan'] ?? false) && $catatan === null) {
            throw new AturanBisnisException('Alasan wajib diisi.');
        }

        return $catatan;
    }

    /** Akun pelaku wajib tertaut ke pegawai aktif pada tahun dokumen (kecuali super-admin dengan bypass kontrol). */
    private function pegawaiPelaku(User $user, int $tahun): ?Pegawai
    {
        $pegawai = $user->pegawaiAktif($tahun);
        if ($pegawai === null && $user->bypassKontrol()) {
            $this->tandaiDilewati('pegawai');

            return null;
        }

        return $pegawai ?? throw new AturanBisnisException(
            'Akun Anda belum tertaut ke data pegawai aktif TA '.$tahun.'. Hubungi admin untuk menautkannya di Manajemen User.'
        );
    }

    private function cekPemisahanTugas(Model $dokumen, User $user, ?Pegawai $pegawai): void
    {
        if ($dokumen->getAttribute('created_by') !== null && (int) $dokumen->created_by === (int) $user->id) {
            throw new AturanBisnisException('Pemisahan tugas: Anda tidak dapat memproses dokumen yang Anda buat sendiri.');
        }

        $pengaju = ApprovalLog::query()
            ->where('dokumen_type', $dokumen->getMorphClass())
            ->where('dokumen_id', $dokumen->getKey())
            ->whereIn('langkah', ['ajukan', 'kirim-bud'])
            ->latest('id')
            ->first(['id_pegawai', 'id_user']);

        $samaPegawai = $pegawai !== null && $pengaju?->id_pegawai !== null && (int) $pengaju->id_pegawai === (int) $pegawai->id;
        $samaAkun = $pengaju?->id_user !== null && (int) $pengaju->id_user === (int) $user->id;
        if ($samaPegawai || $samaAkun) {
            throw new AturanBisnisException('Pemisahan tugas: Anda tidak dapat memproses dokumen yang Anda ajukan sendiri.');
        }
    }

    private function isiAlasan(Model $dokumen, array $aturan, ?string $catatan): void
    {
        $kolom = $this->definisi($dokumen)['kolom_alasan'];

        if ($kolom && ($aturan['alasan'] ?? false)) {
            $dokumen->forceFill([$kolom => $catatan]);
        }
    }

    private function beriNomor(Model $dokumen, array $aturan): void
    {
        if (! empty($aturan['nomor']) && PenomoranService::mendukung($dokumen->getMorphClass())) {
            $this->penomoran->berikan($dokumen, $aturan['nomor']);
        }
    }

    private function tulisLog(Model $dokumen, string $aksi, ?string $dari, string $ke, ?Pegawai $pegawai, ?string $catatan, User $user): void
    {
        $dilewati = array_keys($this->dilewati);
        $this->dilewati = [];

        ApprovalLog::query()->create([
            'dokumen_type' => $dokumen->getMorphClass(),
            'dokumen_id' => $dokumen->getKey(),
            'langkah' => $aksi,
            'status_dari' => $dari,
            'status_ke' => $ke,
            'id_pegawai' => $pegawai?->id,
            'id_user' => $user->id,
            'waktu' => now(),
            'catatan' => $catatan,
            'kontrol_dilewati' => $dilewati ? implode(',', $dilewati) : null,
        ]);
    }
}
