<?php

namespace App\Http\Requests\Penatausahaan;

use Illuminate\Foundation\Http\FormRequest;

/** Aturan bisnis (cakupan unit, satu rekening aktif, nomor unik per TA) di RekeningSkpdService. */
class RekeningSkpdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('no_rekening'))) {
            $this->merge(['no_rekening' => preg_replace('/\s+/', '', $this->input('no_rekening'))]);
        }
    }

    public function rules(): array
    {
        return [
            'id_unit' => [$this->route('id') ? 'nullable' : 'required', 'integer'],
            'jenis' => ['nullable', 'in:pengeluaran,penerimaan'],
            'id_bank' => ['required', 'integer', 'exists:bank,id'],
            'no_rekening' => ['required', 'string', 'max:50', 'regex:/^[0-9.\-]+$/'],
            'nama_rekening' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['no_rekening.regex' => 'Nomor rekening hanya berisi angka, titik, atau tanda hubung.'];
    }

    public function attributes(): array
    {
        return ['id_unit' => 'Unit', 'id_bank' => 'Bank', 'no_rekening' => 'Nomor rekening', 'nama_rekening' => 'Nama rekening'];
    }
}
