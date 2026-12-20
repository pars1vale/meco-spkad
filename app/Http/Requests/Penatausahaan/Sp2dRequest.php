<?php

namespace App\Http\Requests\Penatausahaan;

use Illuminate\Foundation\Http\FormRequest;

/** Penerbitan SP2D (F08). Nilai & tujuan bayar disalin dari SPM/SPP oleh Sp2dService. */
class Sp2dRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_spm' => ['required', 'integer'],
            'tanggal_sp2d' => ['required', 'date_format:Y-m-d'],
            'id_rkud' => ['required', 'integer'],
        ];
    }

    public function attributes(): array
    {
        return ['id_spm' => 'SPM', 'tanggal_sp2d' => 'Tanggal SP2D', 'id_rkud' => 'RKUD'];
    }
}
