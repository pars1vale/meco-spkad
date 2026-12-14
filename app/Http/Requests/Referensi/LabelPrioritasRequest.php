<?php

namespace App\Http\Requests\Referensi;

use App\Services\Referensi\LabelPrioritasService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LabelPrioritasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'level' => ['required', Rule::in(array_keys(LabelPrioritasService::LEVEL))],
            'id_wilayah' => ['nullable', 'integer', 'exists:wilayah,id'],
            'nama_label' => ['required', 'string', 'max:1000'],
            'tahun_awal' => ['required', 'integer', 'between:2000,2100'],
            'tahun_akhir' => ['nullable', 'integer', 'between:2000,2100'],
        ];
    }

    public function attributes(): array
    {
        return ['id_wilayah' => 'Wilayah', 'nama_label' => 'Nama label', 'tahun_awal' => 'Tahun awal', 'tahun_akhir' => 'Tahun akhir'];
    }
}
