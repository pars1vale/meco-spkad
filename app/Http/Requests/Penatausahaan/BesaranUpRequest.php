<?php

namespace App\Http\Requests\Penatausahaan;

use Illuminate\Foundation\Http\FormRequest;

/** Aturan bisnis (satu baris per unit-TA, KKPD ≤ UP, ≥ SPP UP) di BesaranUpService. */
class BesaranUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_unit' => [$this->route('id') ? 'nullable' : 'required', 'integer'],
            'besaran_up' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'besaran_up_kkpd' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
        ];
    }

    public function attributes(): array
    {
        return ['id_unit' => 'Unit', 'besaran_up' => 'Besaran UP', 'besaran_up_kkpd' => 'Besaran UP-KKPD'];
    }
}
