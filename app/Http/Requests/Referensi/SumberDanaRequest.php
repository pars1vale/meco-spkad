<?php

namespace App\Http\Requests\Referensi;

use Illuminate\Foundation\Http\FormRequest;

class SumberDanaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode_dana' => ['required', 'string', 'max:50'],
            'nama_dana' => ['required', 'string', 'max:1000'],
            'sumber_dana' => ['nullable', 'string', 'max:100'],
            'active' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['kode_dana' => 'Kode', 'nama_dana' => 'Nama sumber dana', 'sumber_dana' => 'Kelompok sumber dana'];
    }
}
