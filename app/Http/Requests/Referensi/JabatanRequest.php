<?php

namespace App\Http\Requests\Referensi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JabatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // kode dikunci di form saat ubah (tidak terkirim); service mempertahankan kode lama
            'kode' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:30', 'regex:/^[A-Za-z0-9_]+$/',
                Rule::unique('jabatan', 'kode')->ignore($this->route('id'))],
            'nama_jabatan' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['kode' => 'Kode', 'nama_jabatan' => 'Nama jabatan'];
    }
}
