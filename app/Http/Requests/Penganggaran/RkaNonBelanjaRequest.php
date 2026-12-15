<?php

namespace App\Http\Requests\Penganggaran;

use Illuminate\Foundation\Http\FormRequest;

/** RKA pendapatan / pembiayaan. Aturan bisnis (jadwal, unit, akun) di RkaNonBelanjaService. */
class RkaNonBelanjaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_unit' => [$this->route('id') ? 'nullable' : 'required', 'integer'],
            'id_akun' => ['required', 'integer'],
            'id_sumber_dana' => ['nullable', 'integer'],
            'uraian' => ['required', 'string', 'max:2000'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'nilai' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
        ];
    }

    public function attributes(): array
    {
        return ['id_unit' => 'Unit', 'id_akun' => 'Akun', 'id_sumber_dana' => 'Sumber dana', 'uraian' => 'Uraian', 'keterangan' => 'Keterangan', 'nilai' => 'Nilai'];
    }
}
