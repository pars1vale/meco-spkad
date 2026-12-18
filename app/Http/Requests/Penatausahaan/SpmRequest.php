<?php

namespace App\Http\Requests\Penatausahaan;

use Illuminate\Foundation\Http\FormRequest;

/** Header SPM (F06). SPP hanya dipilih saat dibuat; nilai disalin dari SPP oleh SpmService. */
class SpmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_spp' => [$this->route('id') ? 'nullable' : 'required', 'integer'],
            'tanggal_spm' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return ['id_spp' => 'SPP', 'tanggal_spm' => 'Tanggal SPM'];
    }
}
