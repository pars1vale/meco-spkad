<?php

namespace App\Http\Requests\Penatausahaan;

use App\Services\Penatausahaan\KontrakService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Aturan bisnis (DPA aktif, Σ kontrak ≤ anggaran DPA, nomor unik per unit-TA, kunci setelah dipakai SPP) di KontrakService. */
class KontrakRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_unit' => ['required', 'integer'],
            'id_sub_kegiatan' => ['required', 'integer', 'exists:sub_kegiatan,id'],
            'id_pihak_ketiga' => ['required', 'integer'],
            'nomor_kontrak' => ['required', 'string', 'max:100'],
            'tanggal_kontrak' => ['required', 'date'],
            'nilai_kontrak' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date'],
            'status' => ['required', Rule::in(array_keys(KontrakService::STATUS))],
        ];
    }

    public function attributes(): array
    {
        return [
            'id_unit' => 'Unit', 'id_sub_kegiatan' => 'Sub kegiatan', 'id_pihak_ketiga' => 'Pihak ketiga', 'nomor_kontrak' => 'Nomor kontrak',
            'tanggal_kontrak' => 'Tanggal kontrak', 'nilai_kontrak' => 'Nilai kontrak', 'tanggal_mulai' => 'Tanggal mulai', 'tanggal_selesai' => 'Tanggal selesai',
        ];
    }
}
