<?php

namespace App\Http\Requests\StandarHarga;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KelompokStandarHargaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode_kel_standar_harga' => ['required', 'string', 'max:50', 'regex:/^\d+(\.\d+)*$/',
                Rule::unique('kelompok_standar_harga', 'kode_kel_standar_harga')->ignore($this->route('id'))],
            'nama_kel_standar_harga' => ['required', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['kode_kel_standar_harga' => 'Kode kelompok', 'nama_kel_standar_harga' => 'Nama kelompok'];
    }
}
