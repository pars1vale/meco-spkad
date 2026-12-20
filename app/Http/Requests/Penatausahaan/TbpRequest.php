<?php

namespace App\Http\Requests\Penatausahaan;

use App\Services\Penatausahaan\TbpService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Header TBP (P01). Unit hanya dipilih saat dibuat; rincian disimpan lewat TbpController::simpanRincian(). */
class TbpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_unit' => [$this->route('id') ? 'nullable' : 'required', 'integer'],
            'tanggal_tbp' => ['required', 'date_format:Y-m-d'],
            'nama_penyetor' => ['required', 'string', 'max:255'],
            'alamat_penyetor' => ['nullable', 'string', 'max:1000'],
            'cara_bayar' => ['required', Rule::in(array_keys(TbpService::CARA))],
            'uraian' => ['required', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['id_unit' => 'Unit', 'tanggal_tbp' => 'Tanggal TBP', 'nama_penyetor' => 'Nama penyetor', 'alamat_penyetor' => 'Alamat penyetor',
            'cara_bayar' => 'Cara terima', 'uraian' => 'Uraian'];
    }
}
