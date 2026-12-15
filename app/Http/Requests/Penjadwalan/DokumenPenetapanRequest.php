<?php

namespace App\Http\Requests\Penjadwalan;

use App\Services\Penjadwalan\DokumenPenetapanService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DokumenPenetapanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_jadwal' => ['required', 'integer'],
            'jenis' => ['required', Rule::in(array_keys(DokumenPenetapanService::JENIS))],
            'nomor' => ['required', 'string', 'max:100'],
            'tanggal' => ['required', 'date'],
            'berkas' => [$this->isMethod('post') ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return ['id_jadwal' => 'Jadwal', 'berkas' => 'Berkas PDF'];
    }
}
