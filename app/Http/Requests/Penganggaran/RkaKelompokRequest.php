<?php

namespace App\Http\Requests\Penganggaran;

use Illuminate\Foundation\Http\FormRequest;

class RkaKelompokRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // tipe hanya dipakai saat tambah; tidak dapat diubah
            'tipe' => [$this->isMethod('post') ? 'required' : 'nullable', 'in:subtitle,paket'],
            'id_induk' => ['nullable', 'integer'],
            'uraian' => ['required', 'string', 'max:1000'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:99999'],
        ];
    }

    public function attributes(): array
    {
        return ['tipe' => 'Tipe', 'id_induk' => 'Subtitle', 'uraian' => 'Uraian', 'urutan' => 'Urutan'];
    }
}
