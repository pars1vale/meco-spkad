<?php

namespace App\Http\Requests\Penatausahaan;

use App\Services\Penatausahaan\PihakKetigaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Aturan bisnis (rekening lengkap/kosong, rekening unik) di PihakKetigaService. */
class PihakKetigaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // NPWP & nomor rekening sering ditempel dengan spasi/titik/tanda hubung
        if (is_string($this->input('npwp'))) {
            $this->merge(['npwp' => preg_replace('/[\s.\-]/', '', $this->input('npwp')) ?: null]);
        }
        if (is_string($this->input('no_rekening'))) {
            $this->merge(['no_rekening' => preg_replace('/\s+/', '', $this->input('no_rekening')) ?: null]);
        }
    }

    public function rules(): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(PihakKetigaService::JENIS))],
            'nama' => ['required', 'string', 'max:255'],
            'npwp' => ['nullable', 'regex:/^\d{15,16}$/'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'id_bank' => ['nullable', 'integer', 'exists:bank,id'],
            'no_rekening' => ['nullable', 'string', 'max:50', 'regex:/^[0-9.\-]+$/'],
            'nama_rekening' => ['nullable', 'string', 'max:255'],
            'active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'npwp.regex' => 'NPWP harus 15 atau 16 digit angka.',
            'no_rekening.regex' => 'Nomor rekening hanya berisi angka, titik, atau tanda hubung.',
        ];
    }

    public function attributes(): array
    {
        return ['jenis' => 'Jenis', 'nama' => 'Nama', 'id_bank' => 'Bank', 'no_rekening' => 'Nomor rekening', 'nama_rekening' => 'Nama pemilik rekening'];
    }
}
