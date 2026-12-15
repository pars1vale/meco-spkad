<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;

class PerangkatDaerahRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_induk' => ['nullable', 'integer'],
            'kode_unit' => ['required', 'string', 'max:50', 'regex:/^[0-9A-Za-z]+(\.[0-9A-Za-z]+)*$/'],
            'nama_unit' => ['required', 'string', 'max:1000'],
            'active' => ['required', 'boolean'],
            'bidang_urusan' => ['present', 'array'],
            'bidang_urusan.*' => ['integer'],
        ];
    }

    public function attributes(): array
    {
        return ['id_induk' => 'Induk', 'kode_unit' => 'Kode unit', 'nama_unit' => 'Nama unit', 'bidang_urusan' => 'Bidang urusan'];
    }
}
