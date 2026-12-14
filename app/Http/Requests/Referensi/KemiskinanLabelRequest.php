<?php

namespace App\Http\Requests\Referensi;

use Illuminate\Foundation\Http\FormRequest;

class KemiskinanLabelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kelompok_teks' => ['required', 'string', 'max:2000'],
            'sifat_teks' => ['nullable', 'string', 'max:2000'],
            'strategi_teks' => ['nullable', 'string', 'max:2000'],
            'active' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['kelompok_teks' => 'Kelompok', 'sifat_teks' => 'Sifat', 'strategi_teks' => 'Strategi'];
    }
}
