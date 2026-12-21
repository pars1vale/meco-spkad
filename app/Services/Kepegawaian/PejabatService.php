<?php

namespace App\Services\Kepegawaian;

use App\Exceptions\AturanBisnisException;
use App\Models\Kepegawaian\Pegawai;
use App\Models\Kepegawaian\UnitPejabat;
use App\Models\Organisasi\Unit;
use App\Models\Referensi\Jabatan;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pejabat pengelola keuangan per unit (unit_pejabat): sumber penandatangan dokumen.
 *
 * Aturan:
 *  - hanya jabatan sistem (Jabatan::SISTEM); pegawai harus aktif pada TA yang sama dan ditempatkan di SKPD yang sama
 *  - PA hanya pada SKPD; jabatan tingkat pemda (PA, PPKD, BUD, Kuasa BUD) hanya oleh user dengan data.semua-unit
 *  - jabatan TUNGGAL: satu pejabat aktif per unit pada periode yang sama; PPKD & BUD: satu untuk seluruh pemda
 *  - masa berlaku harus beririsan dengan TA
 */
class PejabatService extends MasterDataService
{
    public const STATUS = ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'];

    /** Satu pejabat aktif per unit pada periode yang sama. PPTK & Kuasa BUD boleh lebih dari satu. */
    public const TUNGGAL_PER_UNIT = ['PA', 'KPA', 'PPK_SKPD', 'BP_PENGELUARAN', 'BP_PENERIMAAN'];

    /** Satu pejabat aktif untuk seluruh pemda pada periode yang sama. */
    public const TUNGGAL_PEMDA = ['PPKD', 'BUD'];

    /** Ditetapkan oleh BKAD (user dengan data.semua-unit), bukan oleh SKPD sendiri. */
    public const JABATAN_PEMDA = ['PA', 'PPKD', 'BUD', 'KUASA_BUD'];

    protected function model(): string
    {
        return UnitPejabat::class;
    }

    public function kolomCari(): array
    {
        return ['pegawai_profil.nama', 'pegawai_profil.nip', 'unit.nama_unit', 'unit.kode_unit', 'jabatan.nama_jabatan'];
    }

    public function urutDefault(): ?string
    {
        return 'unit.kode_unit';
    }

    public function query(array $filter = []): Builder
    {
        return UnitPejabat::query()
            ->select('unit_pejabat.*')
            ->join('unit', 'unit.id', '=', 'unit_pejabat.id_unit')
            ->join('jabatan', 'jabatan.id', '=', 'unit_pejabat.id_jabatan')
            ->join('pegawai', 'pegawai.id', '=', 'unit_pejabat.id_pegawai')
            ->join('pegawai_profil', 'pegawai_profil.id', '=', 'pegawai.id_pegawai_profil')
            ->with(['unit', 'jabatan', 'pegawai.pegawaiProfil'])
            ->where('unit_pejabat.tahun_anggaran', $this->tahun())
            ->aksesUnit()
            ->when($filter['unit'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('unit_pejabat.id_unit', $v)->orWhere('unit.id_induk', $v)))
            ->when($filter['jabatan'] ?? null, fn ($q, $v) => $q->where('unit_pejabat.id_jabatan', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('unit_pejabat.status', $v));
    }

    protected function queryHapus(): Builder
    {
        return $this->query();
    }

    public function cari(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function label(Model $model): string
    {
        return $model->jabatan->kode.' '.$model->unit->kode_unit.' – '.$model->pegawai->pegawaiProfil->nama;
    }

    /** [id jabatan => nama] untuk jabatan sistem, urut seperti Jabatan::SISTEM. */
    public static function opsiJabatan(): array
    {
        $ada = Jabatan::query()->whereIn('kode', array_keys(Jabatan::SISTEM))->pluck('id', 'kode');

        return collect(Jabatan::SISTEM)->filter(fn ($n, $kode) => isset($ada[$kode]))
            ->mapWithKeys(fn ($nama, $kode) => [$ada[$kode] => $nama])->all();
    }

    /**
     * Pejabat aktif untuk jabatan pada tanggal tertentu (sumber penandatangan dokumen, langkah 12).
     * PPKD/BUD/Kuasa BUD dicari di seluruh pemda; jabatan lain di unit tersebut.
     */
    public function penandatangan(string $kodeJabatan, ?int $idUnit, int $tahun, ?Carbon $tanggal = null): ?UnitPejabat
    {
        $tanggal ??= now();

        return UnitPejabat::query()
            ->with(['pegawai.pegawaiProfil', 'jabatan'])
            ->where('tahun_anggaran', $tahun)
            ->where('status', 'aktif')
            ->whereHas('jabatan', fn ($q) => $q->where('kode', $kodeJabatan))
            ->when(! in_array($kodeJabatan, ['PPKD', 'BUD', 'KUASA_BUD'], true), fn ($q) => $q->where('id_unit', $idUnit))
            ->whereDate('berlaku_mulai', '<=', $tanggal)
            ->where(fn ($q) => $q->whereNull('berlaku_selesai')->orWhereDate('berlaku_selesai', '>=', $tanggal))
            ->orderByDesc('berlaku_mulai')
            ->first();
    }

    /**
     * Jabatan aktif pegawai user login pada hari ini di antara $kode, urut sesuai $kode (yang pertama didahulukan).
     * Dipakai bila penandatangan = pelaku (otorisasi SPD, penerbitan SP2D oleh BUD / Kuasa BUD).
     *
     * @param  list<string>  $kode
     */
    public function jabatanPelaku(array $kode, int $tahun): ?UnitPejabat
    {
        $pegawai = auth()->user()?->pegawaiAktif($tahun);
        if ($pegawai === null) {
            return null;
        }

        return UnitPejabat::query()->with(['jabatan', 'pegawai.pegawaiProfil'])
            ->where('id_pegawai', $pegawai->id)->where('tahun_anggaran', $tahun)->where('status', 'aktif')
            ->whereHas('jabatan', fn ($q) => $q->whereIn('kode', $kode))
            ->whereDate('berlaku_mulai', '<=', now())
            ->where(fn ($q) => $q->whereNull('berlaku_selesai')->orWhereDate('berlaku_selesai', '>=', now()))
            ->get()
            ->sortBy(fn (UnitPejabat $p) => array_search($p->jabatan->kode, $kode, true))
            ->first();
    }

    /**
     * Penandatangan = pelaku (jabatanPelaku). Bila pelaku bukan pejabat dan ia super-admin dengan bypass kontrol
     * (User::bypassKontrol()), dipakai pejabat aktif pertama sesuai urutan $kode yang tercatat, dan [1] = true
     * (pemanggil menandai kontrol 'pejabat' dilewati). Tanpa pejabat tercatat sama sekali → galat.
     *
     * @param  list<string>  $kode
     * @return array{0: UnitPejabat|null, 1: bool} [pejabat, dilewati]
     */
    public function penandatanganPelaku(array $kode, int $tahun): array
    {
        $pejabat = $this->jabatanPelaku($kode, $tahun);
        if ($pejabat !== null || ! auth()->user()?->bypassKontrol()) {
            return [$pejabat, false];
        }
        foreach ($kode as $k) {
            if ($p = $this->penandatangan($k, null, $tahun)) {
                return [$p, true];
            }
        }

        throw new AturanBisnisException('Belum ada pejabat '.implode(' / ', array_map(fn ($k) => str_replace('_', ' ', $k), $kode))
            .' aktif pada TA '.$tahun.' sebagai penandatangan. Tetapkan di menu Pengaturan → Pejabat Pengelola Keuangan.');
    }

    protected function siapkan(array $data, Model $model): array
    {
        $tahun = $model->exists ? $model->tahun_anggaran : $this->tahun();
        $data['tahun_anggaran'] = $tahun;

        $unit = Unit::query()->where('tahun_anggaran', $tahun)->aksesUnit()->find($data['id_unit'])
            ?? throw new AturanBisnisException('Unit tidak ditemukan pada TA aktif atau di luar cakupan akses Anda.');

        $jabatan = Jabatan::query()->whereKey($data['id_jabatan'])->whereIn('kode', array_keys(Jabatan::SISTEM))->first()
            ?? throw new AturanBisnisException('Jabatan harus salah satu jabatan pengelola keuangan.');

        if (in_array($jabatan->kode, self::JABATAN_PEMDA, true) && ! auth()->user()?->aksesSemuaUnit()) {
            throw new AturanBisnisException("{$jabatan->nama_jabatan} ditetapkan oleh BKAD, bukan oleh perangkat daerah.");
        }
        if ($model->exists && in_array($model->jabatan->kode, self::JABATAN_PEMDA, true) && ! auth()->user()?->aksesSemuaUnit()) {
            throw new AturanBisnisException("{$model->jabatan->nama_jabatan} ditetapkan oleh BKAD, bukan oleh perangkat daerah.");
        }
        if ($jabatan->kode === 'PA' && $unit->id_induk !== null) {
            throw new AturanBisnisException('Pengguna Anggaran hanya ditetapkan pada SKPD, bukan sub unit; gunakan KPA untuk sub unit.');
        }

        $pegawai = Pegawai::query()->with(['unit', 'pegawaiProfil'])->where('tahun_anggaran', $tahun)->find($data['id_pegawai'])
            ?? throw new AturanBisnisException('Pegawai tidak ditemukan pada TA aktif.');
        if ($pegawai->status !== 'aktif') {
            throw new AturanBisnisException("{$pegawai->pegawaiProfil->nama} tidak berstatus aktif pada TA $tahun.");
        }
        if (($pegawai->unit->id_induk ?? $pegawai->unit->id) !== ($unit->id_induk ?? $unit->id)) {
            throw new AturanBisnisException("{$pegawai->pegawaiProfil->nama} ditempatkan di {$pegawai->unit->nama_unit}, bukan di SKPD unit ini.");
        }

        $mulai = Carbon::parse($data['berlaku_mulai'])->startOfDay();
        $selesai = isset($data['berlaku_selesai']) ? Carbon::parse($data['berlaku_selesai'])->startOfDay() : null;
        if ($mulai->year > $tahun || ($selesai !== null && $selesai->year < $tahun)) {
            throw new AturanBisnisException("Masa berlaku harus mencakup sebagian TA $tahun.");
        }

        if ($data['status'] === 'aktif') {
            $this->cekTunggal($jabatan, $unit, $tahun, $mulai, $selesai, $model);
        }

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        if (in_array($model->jabatan->kode, self::JABATAN_PEMDA, true) && ! auth()->user()?->aksesSemuaUnit()) {
            throw new AturanBisnisException("{$model->jabatan->nama_jabatan} ditetapkan oleh BKAD, bukan oleh perangkat daerah.");
        }
        if (! auth()->user()?->bolehAksesUnit($model->id_unit, $model->tahun_anggaran)) {
            throw new AturanBisnisException('Pejabat ini berada di luar cakupan unit Anda.');
        }
    }

    private function cekTunggal(Jabatan $jabatan, Unit $unit, int $tahun, Carbon $mulai, ?Carbon $selesai, Model $model): void
    {
        $perUnit = in_array($jabatan->kode, self::TUNGGAL_PER_UNIT, true);
        if (! $perUnit && ! in_array($jabatan->kode, self::TUNGGAL_PEMDA, true)) {
            return;
        }

        $bentrok = UnitPejabat::query()
            ->with(['pegawai.pegawaiProfil', 'unit'])
            ->where('tahun_anggaran', $tahun)
            ->where('id_jabatan', $jabatan->id)
            ->where('status', 'aktif')
            ->when($perUnit, fn ($q) => $q->where('id_unit', $unit->id))
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))
            ->when($selesai, fn ($q) => $q->whereDate('berlaku_mulai', '<=', $selesai))
            ->where(fn ($q) => $q->whereNull('berlaku_selesai')->orWhereDate('berlaku_selesai', '>=', $mulai))
            ->first();

        if ($bentrok) {
            $periode = $bentrok->berlaku_mulai->format('d-m-Y').' s.d. '.($bentrok->berlaku_selesai?->format('d-m-Y') ?? 'sekarang');
            throw new AturanBisnisException(sprintf(
                '%s %s sudah dijabat %s (%s). Isi tanggal selesai atau nonaktifkan pejabat tersebut terlebih dahulu.',
                $jabatan->nama_jabatan,
                $perUnit ? 'di '.$bentrok->unit->nama_unit : 'pemda',
                $bentrok->pegawai->pegawaiProfil->nama,
                $periode,
            ));
        }
    }
}
