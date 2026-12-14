<?php

namespace App\Http\Requests\Referensi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SatuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['nama_satuan' => ['required', 'string', 'max:100', Rule::unique('satuan', 'nama_satuan')->ignore($this->route('id'))]];
    }

    public function attributes(): array
    {
        return ['nama_satuan' => 'Nama satuan'];
    }
}
