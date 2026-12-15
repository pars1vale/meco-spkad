<?php

namespace App\Http\Requests\Penjadwalan;

use App\Services\Penjadwalan\TahapService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TahapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_]+$/', Rule::unique('tahap', 'kode')->ignore($this->route('id'))],
            'nama_tahap' => ['required', 'string', 'max:255'],
            'modul' => ['required', Rule::in(array_keys(TahapService::MODUL))],
            'urutan' => ['required', 'integer', 'between:0,999'],
            'default_allow_sub_kegiatan' => ['required', 'boolean'],
            'default_allow_rincian_belanja' => ['required', 'boolean'],
            'default_allow_rak' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['nama_tahap' => 'Nama tahap'];
    }
}
