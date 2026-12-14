<?php

namespace App\Http\Requests\Referensi;

use App\Services\Referensi\WilayahService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WilayahRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(WilayahService::JENIS))],
            'id_induk' => ['nullable', 'integer', 'exists:wilayah,id'],
            'kode_wilayah' => ['required', 'string', 'max:30'],
            'nama_wilayah' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['id_induk' => 'Wilayah induk', 'kode_wilayah' => 'Kode wilayah', 'nama_wilayah' => 'Nama wilayah'];
    }
}
