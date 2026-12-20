<?php

namespace App\Http\Requests\Spd;

use Illuminate\Foundation\Http\FormRequest;

/** Simpan AKPD: nilai[id_dpa_rincian][bulan 1..12]. */
class AkpdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nilai' => ['required', 'array', 'max:2000'],
            'nilai.*' => ['array'],
            'nilai.*.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999'],
        ];
    }

    protected function passedValidation(): void
    {
        foreach ($this->input('nilai', []) as $bulan) {
            if (array_diff(array_keys($bulan), range(1, 12))) {
                abort(response()->json(['message' => 'Bulan AKPD harus 1 sampai 12.'], 422));
            }
        }
    }

    public function attributes(): array
    {
        return ['nilai.*.*' => 'Nilai AKPD'];
    }
}
