<?php

namespace App\Http\Requests\Penjadwalan;

use Illuminate\Foundation\Http\FormRequest;

class JadwalUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_jadwal' => ['required', 'integer'],
            'id_unit' => ['required', 'integer'],
            'waktu_selesai_override' => ['required', 'date'],
            'alasan' => ['required', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['id_jadwal' => 'Jadwal', 'id_unit' => 'Unit', 'waktu_selesai_override' => 'Batas waktu baru', 'alasan' => 'Alasan'];
    }
}
