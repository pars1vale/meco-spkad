<?php

namespace App\Http\Requests\Penganggaran;

use Illuminate\Foundation\Http\FormRequest;

class RakRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // nilai[id_rincian][bulan 1..12]
            'nilai' => ['required', 'array', 'max:2000'],
            'nilai.*' => ['array'],
            'nilai.*.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
        ];
    }

    protected function passedValidation(): void
    {
        foreach ($this->input('nilai', []) as $bulan) {
            if (array_diff(array_keys($bulan), range(1, 12))) {
                abort(response()->json(['message' => 'Bulan RAK harus 1 sampai 12.'], 422));
            }
        }
    }

    public function attributes(): array
    {
        return ['nilai.*.*' => 'Nilai RAK'];
    }
}
