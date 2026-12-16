<?php

namespace App\Http\Requests\Spd;

use Illuminate\Foundation\Http\FormRequest;

/** Header SPD (F19). Aturan bisnis (kebijakan, DPA aktif, satu SPD per periode) di SpdService. */
class SpdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_unit' => [$this->route('id') ? 'nullable' : 'required', 'integer'],
            'urutan_periode' => ['required', 'integer', 'between:1,12'],
            'bulan_terbit' => ['required', 'integer', 'between:1,12'],
        ];
    }

    public function attributes(): array
    {
        return ['id_unit' => 'SKPD', 'urutan_periode' => 'Periode', 'bulan_terbit' => 'Bulan terbit'];
    }
}
