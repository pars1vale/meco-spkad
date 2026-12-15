<?php

namespace App\Http\Requests\Penganggaran;

use Illuminate\Foundation\Http\FormRequest;

class RenjaSumberDanaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'baris' => ['present', 'array', 'max:50'],
            'baris.*.id_sumber_dana' => ['required', 'integer'],
            'baris.*.nominal' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
        ];
    }

    public function attributes(): array
    {
        return ['baris.*.id_sumber_dana' => 'Sumber dana', 'baris.*.nominal' => 'Nominal'];
    }
}
