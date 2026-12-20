<?php

namespace App\Http\Requests\Penatausahaan;

use App\Services\Penatausahaan\SpjService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Header SPJ (F10). Unit & jenis hanya dipilih saat dibuat; bukti disimpan lewat SpjController::simpanRincian(). */
class SpjRequest extends FormRequest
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
            'jenis' => [$ubah ? 'nullable' : 'required', Rule::in(array_keys(SpjService::JENIS))],
            'periode_awal' => ['required', 'date_format:Y-m-d'],
            'periode_akhir' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return ['id_unit' => 'Unit', 'jenis' => 'Jenis SPJ', 'periode_awal' => 'Awal periode', 'periode_akhir' => 'Akhir periode'];
    }
}
