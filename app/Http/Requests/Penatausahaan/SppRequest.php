<?php

namespace App\Http\Requests\Penatausahaan;

use App\Services\Penatausahaan\SppService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Header SPP (F02). Aturan per jenis (SPD acuan, UP, SPJ GU, pihak ketiga, kontrak) di SppService. */
class SppRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $ubah = (bool) $this->route('id');

        return [
            'id_unit' => [$ubah ? 'nullable' : 'required', 'integer'],
            'jenis' => [$ubah ? 'nullable' : 'required', Rule::in(array_keys(SppService::JENIS))],
            'tanggal_spp' => ['required', 'date'],
            'id_spd' => ['required', 'integer'],
            'id_spj' => ['nullable', 'integer'],
            'id_pihak_ketiga' => ['nullable', 'integer'],
            'id_kontrak' => ['nullable', 'integer'],
            'nilai_spp' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
            'uraian' => ['required', 'string', 'max:2000'],
            'dasar_jenis' => ['nullable', 'string', 'max:100'],
            'dasar_nomor' => ['nullable', 'string', 'max:100'],
            'dasar_tanggal' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id_unit' => 'Unit', 'jenis' => 'Jenis SPP', 'tanggal_spp' => 'Tanggal SPP', 'id_spd' => 'SPD acuan', 'id_spj' => 'SPJ acuan',
            'id_pihak_ketiga' => 'Pihak ketiga', 'id_kontrak' => 'Kontrak', 'nilai_spp' => 'Nilai SPP', 'uraian' => 'Uraian',
            'dasar_jenis' => 'Jenis dokumen dasar', 'dasar_nomor' => 'Nomor dokumen dasar', 'dasar_tanggal' => 'Tanggal dokumen dasar',
        ];
    }
}
