<?php

namespace App\Http\Requests\Penjadwalan;

use Illuminate\Foundation\Http\FormRequest;

class PeriodeRpjmdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['tahun_awal' => ['required', 'integer', 'between:2000,2096']];
    }

    public function attributes(): array
    {
        return ['tahun_awal' => 'Tahun awal'];
    }
}
