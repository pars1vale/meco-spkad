<?php

namespace App\Http\Requests\Penatausahaan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JenisRkudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('kode_jenis_rkud'))) {
            $this->merge(['kode_jenis_rkud' => strtoupper(trim($this->input('kode_jenis_rkud')))]);
        }
    }

    public function rules(): array
    {
        return [
            'kode_jenis_rkud' => ['required', 'string', 'max:20', Rule::unique('jenis_rkud', 'kode_jenis_rkud')->ignore($this->route('id'))],
            'nama_jenis_rkud' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['kode_jenis_rkud' => 'Kode jenis', 'nama_jenis_rkud' => 'Nama jenis'];
    }
}
