<?php

namespace App\Http\Requests\Penatausahaan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BankRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('kode_bank'))) {
            $this->merge(['kode_bank' => strtoupper(trim($this->input('kode_bank')))]);
        }
    }

    public function rules(): array
    {
        return [
            'kode_bank' => ['required', 'string', 'max:20', Rule::unique('bank', 'kode_bank')->ignore($this->route('id'))],
            'nama_bank' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['kode_bank' => 'Kode bank', 'nama_bank' => 'Nama bank'];
    }
}
