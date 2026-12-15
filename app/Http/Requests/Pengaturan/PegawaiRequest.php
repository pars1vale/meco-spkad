<?php

namespace App\Http\Requests\Pengaturan;

use App\Services\Kepegawaian\PegawaiService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PegawaiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // NIP/NIK/NPWP sering ditempel dengan spasi, titik, atau tanda hubung
        foreach (['nip', 'nik', 'npwp'] as $k) {
            if (is_string($this->input($k))) {
                $this->merge([$k => preg_replace('/[\s.\-]/', '', $this->input($k)) ?: null]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'nip' => ['nullable', 'regex:/^\d{18}$/'],
            'nama' => ['required', 'string', 'max:255'],
            'nik' => ['nullable', 'regex:/^\d{16}$/'],
            'npwp' => ['nullable', 'regex:/^\d{15,16}$/'],
            'id_pangkat_golongan' => ['nullable', 'integer', 'exists:pangkat_golongan,id'],
            'tanggal_lahir' => ['nullable', 'date', 'before:today'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'id_unit' => ['required', 'integer'],
            'id_jabatan' => ['nullable', 'integer', 'exists:jabatan,id'],
            'id_atasan' => ['nullable', 'integer'],
            'status' => ['required', Rule::in(array_keys(PegawaiService::STATUS))],
        ];
    }

    public function messages(): array
    {
        return [
            'nip.regex' => 'NIP harus 18 digit angka.',
            'nik.regex' => 'NIK harus 16 digit angka.',
            'npwp.regex' => 'NPWP harus 15 atau 16 digit angka.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nama' => 'Nama', 'id_pangkat_golongan' => 'Pangkat/golongan', 'tanggal_lahir' => 'Tanggal lahir',
            'id_unit' => 'Unit', 'id_jabatan' => 'Jabatan', 'id_atasan' => 'Atasan',
        ];
    }
}
