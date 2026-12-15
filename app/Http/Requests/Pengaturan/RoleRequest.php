<?php

namespace App\Http\Requests\Pengaturan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($this->route('id'))],
        ];
    }

    public function messages(): array
    {
        return ['name.regex' => 'Kode role hanya huruf kecil, angka, dan tanda hubung (mis. operator-bidang).'];
    }

    public function attributes(): array
    {
        return ['name' => 'Kode role'];
    }
}
