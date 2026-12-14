<?php

namespace App\Models;

use App\Models\Kepegawaian\Pegawai;
use App\Models\Kepegawaian\PegawaiProfil;
use App\Models\Organisasi\Unit;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Akun login. Identitas (nama, NIP, pangkat) ada di pegawai_profil; hak akses lewat Spatie roles.
 * Akun yang menyetujui dokumen wajib tertaut ke pegawai_profil (approval_log.id_pegawai NOT NULL).
 */
class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'id_pegawai_profil',
        'username',
        'password',
        'active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @var array<int, array<int, int>> cache unitIdsAkses per tahun dalam satu request */
    private array $unitIdsCache = [];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    public function pegawaiProfil(): BelongsTo
    {
        return $this->belongsTo(PegawaiProfil::class, 'id_pegawai_profil');
    }

    /** Nama tampilan (hanya-baca): nama pegawai, atau username bila belum tertaut. */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => $this->pegawaiProfil?->nama ?? $this->username);
    }

    /** NIP tampilan (hanya-baca). */
    protected function nip(): Attribute
    {
        return Attribute::get(fn () => $this->pegawaiProfil?->nip);
    }

    /** Penempatan pegawai aktif pada tahun anggaran (default: tahun di sesi). */
    public function pegawaiAktif(?int $tahun = null): ?Pegawai
    {
        if ($this->id_pegawai_profil === null) {
            return null;
        }

        return Pegawai::query()
            ->where('id_pegawai_profil', $this->id_pegawai_profil)
            ->where('tahun_anggaran', $tahun ?? (int) session('tahun_anggaran'))
            ->where('status', 'aktif')
            ->first();
    }

    public function aksesSemuaUnit(): bool
    {
        return $this->can('data.semua-unit');
    }

    /** Boleh mengakses data milik unit ini? (dipakai Gate 'akses-unit' dan DokumenWorkflowService) */
    public function bolehAksesUnit(?int $idUnit, ?int $tahun = null): bool
    {
        if ($this->aksesSemuaUnit()) {
            return true;
        }

        return $idUnit !== null && in_array($idUnit, $this->unitIdsAkses($tahun), true);
    }

    /**
     * Unit yang boleh diakses: unit penempatan pegawai aktif + sub unitnya.
     *
     * @return array<int, int>
     */
    public function unitIdsAkses(?int $tahun = null): array
    {
        $tahun ??= (int) session('tahun_anggaran');

        if (isset($this->unitIdsCache[$tahun])) {
            return $this->unitIdsCache[$tahun];
        }

        $unitIds = $this->id_pegawai_profil === null ? collect() : Pegawai::query()
            ->where('id_pegawai_profil', $this->id_pegawai_profil)
            ->where('tahun_anggaran', $tahun)
            ->where('status', 'aktif')
            ->pluck('id_unit');

        $ids = $unitIds->isEmpty() ? [] : Unit::query()
            ->whereIn('id', $unitIds)
            ->orWhereIn('id_induk', $unitIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->unitIdsCache[$tahun] = $ids;
    }
}
