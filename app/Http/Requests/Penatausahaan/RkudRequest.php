<?php

namespace App\Http\Requests\Penatausahaan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RkudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nomor_rekening'))) {
            $this->merge(['nomor_rekening' => preg_replace('/\s+/', '', $this->input('nomor_rekening'))]);
        }
    }

    public function rules(): array
    {
        return [
            'id_jenis_rkud' => ['required', 'integer', 'exists:jenis_rkud,id'],
            'id_bank' => ['required', 'integer', 'exists:bank,id'],
            'nama_rekening' => ['required', 'string', 'max:255'],
            'nomor_rekening' => ['required', 'string', 'max:50', 'regex:/^[0-9.\-]+$/', Rule::unique('rkud', 'nomor_rekening')->ignore($this->route('id'))],
        ];
    }

    public function messages(): array
    {
        return ['nomor_rekening.regex' => 'Nomor rekening hanya berisi angka, titik, atau tanda hubung.'];
    }

    public function attributes(): array
    {
        return ['id_jenis_rkud' => 'Jenis RKUD', 'id_bank' => 'Bank', 'nama_rekening' => 'Nama rekening', 'nomor_rekening' => 'Nomor rekening'];
    }
}
