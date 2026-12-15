<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($this->route('id'))],
            // wajib saat tambah dicek di UserService; saat ubah kosong = tidak diganti
            'password' => ['nullable', 'string', 'max:100', Password::min(8)->letters()->numbers()],
            'id_pegawai_profil' => ['nullable', 'integer', 'exists:pegawai_profil,id'],
            'roles' => ['present', 'array', 'max:12'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.'];
    }

    public function attributes(): array
    {
        return ['username' => 'Username', 'password' => 'Password', 'id_pegawai_profil' => 'Pegawai', 'roles' => 'Role'];
    }
}
