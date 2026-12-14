<?php

namespace App\Http\Requests\Referensi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PangkatGolonganRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode_panggol' => ['required', 'string', 'max:10', Rule::unique('pangkat_golongan', 'kode_panggol')->ignore($this->route('id'))],
            'nama_pangkat' => ['required', 'string', 'max:100'],
            'nama_golongan' => ['required', 'string', 'max:20'],
        ];
    }

    public function attributes(): array
    {
        return ['kode_panggol' => 'Kode', 'nama_pangkat' => 'Pangkat', 'nama_golongan' => 'Golongan'];
    }
}
