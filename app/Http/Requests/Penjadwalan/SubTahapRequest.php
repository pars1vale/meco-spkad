<?php

namespace App\Http\Requests\Penjadwalan;

use Illuminate\Foundation\Http\FormRequest;

class SubTahapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_tahap' => ['required', 'integer', 'exists:tahap,id'],
            'nama_sub_tahap' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['id_tahap' => 'Tahap', 'nama_sub_tahap' => 'Nama sub tahap'];
    }
}
