<?php

namespace App\Models\Concerns;

use App\Models\Sistem\ApprovalLog;
use App\Models\Sistem\DokumenPenandatangan;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Dokumen yang statusnya berpindah lewat DokumenWorkflowService.
 * Kolom status & nomor resmi sengaja TIDAK ada di $fillable: hanya service yang mengubahnya (forceFill).
 * Alias dokumen_type terdaftar di morph map (AppServiceProvider).
 */
trait HasDokumenWorkflow
{
    public function approvalLogs(): MorphMany
    {
        return $this->morphMany(ApprovalLog::class, 'dokumen', 'dokumen_type', 'dokumen_id')->orderBy('waktu');
    }

    public function penandatangan(): MorphMany
    {
        return $this->morphMany(DokumenPenandatangan::class, 'dokumen', 'dokumen_type', 'dokumen_id');
    }
}
