<?php

namespace App\Http\Requests\Referensi;

use App\Services\Referensi\AkunService;
use Illuminate\Foundation\Http\FormRequest;

class AkunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_induk' => ['nullable', 'integer', 'exists:akun,id'],
            'kode_akun' => ['required', 'string', 'max:50', 'regex:/^\d+(\.\d+)*$/'],
            'nama_akun' => ['required', 'string', 'max:1000'],
            'active' => ['required', 'boolean'],
        ] + array_fill_keys(array_keys(AkunService::FLAG), ['required', 'boolean']);
    }

    public function attributes(): array
    {
        return ['id_induk' => 'Akun induk', 'kode_akun' => 'Kode akun', 'nama_akun' => 'Nama akun'] + AkunService::FLAG;
    }
}
