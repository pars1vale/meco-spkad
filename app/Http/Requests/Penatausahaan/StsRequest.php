<?php

namespace App\Http\Requests\Penatausahaan;

use App\Services\Penatausahaan\StsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Header STS. Unit & jenis hanya dipilih saat dibuat; rincian disimpan lewat aksi rincian di StsController. */
class StsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $ubah = (bool) $this->route('id');

        return [
            'id_unit' => [$ubah ? 'nullable' : 'required', 'integer'],
            'jenis' => [$ubah ? 'nullable' : 'required', Rule::in(array_keys(StsService::JENIS))],
            'tanggal_sts' => ['required', 'date_format:Y-m-d'],
            'id_rkud' => ['required', 'integer'],
            'uraian' => ['required', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['id_unit' => 'Unit', 'jenis' => 'Jenis STS', 'tanggal_sts' => 'Tanggal setor', 'id_rkud' => 'RKUD tujuan', 'uraian' => 'Uraian'];
    }
}
