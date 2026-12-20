<?php

namespace App\Models\Spd;

use App\Models\Concerns\HasAksesUnit;
use App\Models\Concerns\HasAudit;
use App\Models\Concerns\HasDokumenWorkflow;
use App\Models\Concerns\HasTahunAnggaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Anggaran Kas Pemerintah Daerah per SKPD pada satu jadwal DPA aktif (langkah 12i). */
class Akpd extends Model
{
    use HasAudit, HasTahunAnggaran, HasAksesUnit, HasDokumenWorkflow;

    protected $table = 'akpd';

    protected $fillable = ['id_jadwal', 'tahun_anggaran', 'id_unit', 'jenis'];

    /** Diubah hanya oleh service (forceFill): status, alasan */

    protected function casts(): array
    {
        return ['tahun_anggaran' => 'integer'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Organisasi\Unit::class, 'id_unit');
    }

    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Penjadwalan\Jadwal::class, 'id_jadwal');
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(AkpdRincian::class, 'id_akpd');
    }
}
