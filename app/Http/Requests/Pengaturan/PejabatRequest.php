<?php

namespace App\Http\Requests\Pengaturan;

use App\Services\Kepegawaian\PejabatService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PejabatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_unit' => ['required', 'integer'],
            'id_jabatan' => ['required', 'integer'],
            'id_pegawai' => ['required', 'integer'],
            'berlaku_mulai' => ['required', 'date'],
            'berlaku_selesai' => ['nullable', 'date', 'after_or_equal:berlaku_mulai'],
            'status' => ['required', Rule::in(array_keys(PejabatService::STATUS))],
        ];
    }

    public function attributes(): array
    {
        return [
            'id_unit' => 'Unit', 'id_jabatan' => 'Jabatan', 'id_pegawai' => 'Pegawai',
            'berlaku_mulai' => 'Berlaku mulai', 'berlaku_selesai' => 'Berlaku selesai',
        ];
    }
}
