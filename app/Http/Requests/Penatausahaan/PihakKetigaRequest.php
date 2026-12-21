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
        foreach (['npwp', 'nik'] as $k) {
            if (is_string($this->input($k))) {
                $this->merge([$k => preg_replace('/[\s.\-]/', '', $this->input($k)) ?: null]);
            }
        }
        if (is_string($this->input('no_rekening'))) {
            $this->merge(['no_rekening' => preg_replace('/\s+/', '', $this->input('no_rekening')) ?: null]);
        }
    }

    public function rules(): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(PihakKetigaService::JENIS))],
            'bentuk' => ['required', Rule::in(array_keys(PihakKetigaService::BENTUK))],
            'kategori' => ['required_if:bentuk,perorangan', 'nullable', Rule::in(array_keys(PihakKetigaService::KATEGORI))],
            'nama' => ['required_if:bentuk,perorangan', 'nullable', 'string', 'max:255'],
            'nama_badan' => ['required_if:bentuk,badan_usaha', 'nullable', 'string', 'max:255'],
            'nama_pic' => ['required_if:bentuk,badan_usaha', 'nullable', 'string', 'max:255'],
            'telepon' => ['required_if:bentuk,badan_usaha', 'nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{6,}$/'],
            'nik' => ['nullable', 'regex:/^\d{16}$/'],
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
            'nik.regex' => 'NIK harus 16 digit angka.',
            'telepon.regex' => 'Nomor telepon hanya berisi angka, spasi, tanda kurung, tanda hubung, atau + di depan.',
            'kategori.required_if' => 'Kategori wajib dipilih untuk pihak ketiga perorangan.',
            'nama.required_if' => 'Nama wajib diisi untuk pihak ketiga perorangan.',
            'nama_badan.required_if' => 'Nama badan usaha wajib diisi.',
            'nama_pic.required_if' => 'Nama PIC wajib diisi untuk badan usaha.',
            'telepon.required_if' => 'Nomor telepon wajib diisi untuk badan usaha.',
            'no_rekening.regex' => 'Nomor rekening hanya berisi angka, titik, atau tanda hubung.',
        ];
    }

    public function attributes(): array
    {
        return ['jenis' => 'Jenis', 'bentuk' => 'Bentuk', 'kategori' => 'Kategori', 'nama' => 'Nama', 'nama_badan' => 'Nama badan usaha',
            'nama_pic' => 'Nama PIC', 'telepon' => 'Nomor telepon', 'nik' => 'NIK', 'id_bank' => 'Bank', 'no_rekening' => 'Nomor rekening', 'nama_rekening' => 'Nama pemilik rekening'];
    }
}
