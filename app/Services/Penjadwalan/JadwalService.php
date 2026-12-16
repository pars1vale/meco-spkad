<?php

namespace App\Services\Penjadwalan;

use App\Exceptions\AturanBisnisException;
use App\Models\Penjadwalan\Jadwal;
use App\Models\Penjadwalan\JadwalUnit;
use App\Models\Penjadwalan\SubTahap;
use App\Models\Penjadwalan\Tahap;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Jadwal penganggaran per tahun anggaran.
 *
 * Status: draft → aktif (buka) → ditutup (tutup) ↔ aktif (buka kembali) → dikunci (kunci, final).
 *  - hanya SATU jadwal berstatus aktif per tahun (input penganggaran selalu masuk ke jadwal aktif)
 *  - jadwal dikunci tidak dapat diubah; jadwal hanya dapat dihapus selagi draft dan belum dipakai
 *  - DPA aktif (is_dpa_aktif) hanya satu per tahun, hanya untuk jadwal dikunci yang semua DPA-nya sudah disahkan BUD; dipakai penatausahaan
 *  - allow_* saat dibuat diisi dari default tahap
 *
 * bolehInput() adalah gerbang input penganggaran (langkah 8): status aktif, dalam rentang waktu
 * (atau perpanjangan unit), dan flag allow_* menyala.
 */
class JadwalService extends MasterDataService
{
    public const STATUS = ['draft' => 'Draft', 'aktif' => 'Aktif', 'ditutup' => 'Ditutup', 'dikunci' => 'Dikunci'];

    /** aksi => [status asal, status tujuan, label] */
    public const TRANSISI = [
        'buka' => [['draft'], 'aktif', 'Buka jadwal'],
        'tutup' => [['aktif'], 'ditutup', 'Tutup jadwal'],
        'buka-kembali' => [['ditutup'], 'aktif', 'Buka kembali'],
        'kunci' => [['ditutup'], 'dikunci', 'Kunci jadwal'],
    ];

    public const FLAG = [
        'allow_sub_kegiatan' => 'Input sub kegiatan',
        'allow_rincian_belanja' => 'Input rincian belanja',
        'allow_rak' => 'Input anggaran kas (RAK)',
    ];

    protected function model(): string
    {
        return Jadwal::class;
    }

    public function kolomCari(): array
    {
        return ['jadwal.nama_jadwal'];
    }

    public function urutDefault(): ?string
    {
        return 'jadwal.waktu_mulai';
    }

    public function query(array $filter = []): Builder
    {
        return Jadwal::query()
            ->with(['tahap', 'subTahap'])
            ->where('jadwal.tahun_anggaran', $filter['tahun'] ?? $this->tahun())
            ->when($filter['tahap'] ?? null, fn ($q, $v) => $q->where('id_tahap', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->whereIn('status', (array) $v));
    }

    public function label(Model $model): string
    {
        return $model->nama_jadwal.' ('.self::STATUS[$model->status ?? 'draft'].')';
    }

    /** Jadwal aktif tahun ini (paling banyak satu). */
    public function jadwalAktif(?int $tahun = null): ?Jadwal
    {
        return Jadwal::query()->where('tahun_anggaran', $tahun ?? $this->tahun())->where('status', 'aktif')->first();
    }

    /** Jadwal yang DPA-nya dipakai penatausahaan tahun ini. */
    public function jadwalDpaAktif(?int $tahun = null): ?Jadwal
    {
        return Jadwal::query()->where('tahun_anggaran', $tahun ?? $this->tahun())->where('is_dpa_aktif', true)->first();
    }

    /**
     * Gerbang input penganggaran untuk unit pada jadwal: status aktif, waktu dalam rentang (perpanjangan unit
     * menggeser batas akhir), dan flag allow_* ($flag) menyala.
     */
    public function bolehInput(Jadwal $jadwal, int $idUnit, string $flag, ?Carbon $saat = null): bool
    {
        $saat ??= now();

        if ($jadwal->status !== 'aktif' || ! $jadwal->getAttribute($flag) || $saat->lt($jadwal->waktu_mulai)) {
            return false;
        }

        $selesai = JadwalUnit::query()->where('id_jadwal', $jadwal->id)->where('id_unit', $idUnit)->value('waktu_selesai_override')
            ?? $jadwal->waktu_selesai;

        return $saat->lte(Carbon::parse($selesai));
    }

    public function ubahStatus(Jadwal $jadwal, string $aksi): Jadwal
    {
        [$dari, $ke, $label] = self::TRANSISI[$aksi] ?? throw new \LogicException("Aksi jadwal '$aksi' tidak dikenal.");

        return DB::transaction(function () use ($jadwal, $dari, $ke, $label) {
            $jadwal = Jadwal::query()->lockForUpdate()->findOrFail($jadwal->id);

            if (! in_array($jadwal->status, $dari, true)) {
                throw new AturanBisnisException(sprintf('%s tidak dapat dilakukan: status jadwal "%s".', $label, self::STATUS[$jadwal->status]));
            }

            if ($ke === 'aktif') {
                $lain = Jadwal::query()->where('tahun_anggaran', $jadwal->tahun_anggaran)->where('status', 'aktif')
                    ->whereKeyNot($jadwal->id)->lockForUpdate()->first();
                if ($lain) {
                    throw new AturanBisnisException("Masih ada jadwal aktif TA {$jadwal->tahun_anggaran}: \"{$lain->nama_jadwal}\". Tutup jadwal tersebut terlebih dahulu.");
                }
            }

            // dokumen anggaran dikunci bersama jadwal lewat menu Penetapan Anggaran (PenetapanService::kunci)
            if ($ke === 'dikunci') {
                foreach (['sub_keg_bl', 'rka_pendapatan', 'rka_pembiayaan'] as $tabel) {
                    if (DB::table($tabel)->where('id_jadwal', $jadwal->id)->whereNull('deleted_at')->where('status', '!=', 'dikunci')->exists()) {
                        throw new AturanBisnisException('Jadwal ini memiliki dokumen anggaran yang belum dikunci. Kunci lewat menu Penganggaran → Penetapan Anggaran.');
                    }
                }
            }

            $jadwal->forceFill(['status' => $ke])->save();

            return $jadwal;
        });
    }

    public function jadikanDpaAktif(Jadwal $jadwal): Jadwal
    {
        return DB::transaction(function () use ($jadwal) {
            $jadwal = Jadwal::query()->lockForUpdate()->findOrFail($jadwal->id);

            if ($jadwal->status !== 'dikunci') {
                throw new AturanBisnisException('Hanya jadwal yang sudah dikunci (anggaran ditetapkan) yang dapat dijadikan DPA aktif.');
            }

            // langkah 9: penatausahaan hanya memakai DPA yang sah
            $dpa = DB::table('dpa')->where('id_jadwal', $jadwal->id)->whereNull('deleted_at');
            if (! $dpa->clone()->exists()) {
                throw new AturanBisnisException('DPA jadwal ini belum dibentuk. Bentuk DPA di menu DPA → Daftar DPA.');
            }
            if ($n = $dpa->clone()->whereNotIn('status', ['disahkan_bud', 'dikunci'])->count()) {
                throw new AturanBisnisException("Masih ada $n DPA pada jadwal ini yang belum disahkan BUD.");
            }

            Jadwal::query()->where('tahun_anggaran', $jadwal->tahun_anggaran)->whereKeyNot($jadwal->id)
                ->where('is_dpa_aktif', true)->get()
                ->each(fn (Jadwal $j) => $j->forceFill(['is_dpa_aktif' => false])->save());

            $jadwal->forceFill(['is_dpa_aktif' => true])->save();

            return $jadwal;
        });
    }

    protected function siapkan(array $data, Model $model): array
    {
        if ($model->exists && $model->status === 'dikunci') {
            throw new AturanBisnisException('Jadwal yang sudah dikunci tidak dapat diubah.');
        }

        $data['tahun_anggaran'] = $model->exists ? $model->tahun_anggaran : $this->tahun();
        $tahap = Tahap::query()->findOrFail($data['id_tahap']);

        if (! empty($data['id_sub_tahap']) && ! SubTahap::query()->whereKey($data['id_sub_tahap'])->where('id_tahap', $tahap->id)->exists()) {
            throw new AturanBisnisException("Sub tahap bukan bagian dari tahap {$tahap->nama_tahap}.");
        }

        if (! empty($data['id_jadwal_sumber'])) {
            $sumber = Jadwal::query()->find($data['id_jadwal_sumber']);
            if (! $sumber || ($model->exists && $sumber->id === $model->id) || $sumber->tahun_anggaran > $data['tahun_anggaran']) {
                throw new AturanBisnisException('Jadwal sumber harus jadwal lain pada TA yang sama atau sebelumnya.');
            }
        }

        if (! $model->exists) {
            foreach (array_keys(self::FLAG) as $flag) {
                $data[$flag] = (bool) $tahap->getAttribute('default_'.$flag);
            }
        }

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        if ($model->status !== 'draft') {
            throw new AturanBisnisException('Hanya jadwal berstatus draft yang dapat dihapus.');
        }

        // jadwal memakai soft delete: FK tidak ikut menjaga, jadi cek pemakaian secara eksplisit
        foreach (['sub_keg_bl' => 'sub kegiatan', 'rka_pendapatan' => 'RKA pendapatan', 'rka_pembiayaan' => 'RKA pembiayaan', 'dpa' => 'DPA', 'spd' => 'SPD', 'dokumen_penetapan' => 'dokumen penetapan'] as $tabel => $nama) {
            if (DB::table($tabel)->where('id_jadwal', $model->id)->exists()) {
                throw new AturanBisnisException("Jadwal tidak dapat dihapus karena sudah memiliki data $nama.");
            }
        }
        if (Jadwal::query()->where('id_jadwal_sumber', $model->id)->exists()) {
            throw new AturanBisnisException('Jadwal tidak dapat dihapus karena menjadi sumber jadwal lain.');
        }
    }
}
