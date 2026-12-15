<?php

namespace App\Http\Requests\Penganggaran;

use App\Services\Penganggaran\RenjaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RenjaIndikatorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'baris' => ['present', 'array', 'max:50'],
            'baris.*.jenis' => ['required', Rule::in(array_keys(RenjaService::JENIS_INDIKATOR))],
            'baris.*.uraian' => ['required', 'string', 'max:2000'],
            'baris.*.id_satuan' => ['nullable', 'integer', 'exists:satuan,id'],
            'baris.*.target' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['baris.*.jenis' => 'Jenis indikator', 'baris.*.uraian' => 'Uraian', 'baris.*.id_satuan' => 'Satuan', 'baris.*.target' => 'Target'];
    }
}
