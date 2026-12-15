<?php

namespace App\Http\Requests\Penganggaran;

use App\Services\Penganggaran\RkaBelanjaService;
use Illuminate\Foundation\Http\FormRequest;

class RkaRincianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_kelompok' => ['required', 'integer'],
            'id_standar_harga' => ['required', 'integer'],
            'id_akun' => ['required', 'integer'],
            'id_sumberdana_subkeg' => ['required', 'integer'],
            'spesifikasi_komponen' => ['nullable', 'string', 'max:2000'],
            'ppn_persen' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'koefisien' => ['required', 'array', 'min:1', 'max:'.RkaBelanjaService::MAKS_KOEFISIEN],
            'koefisien.*.volume' => ['required', 'numeric', 'gt:0', 'max:99999999999999'],
            'koefisien.*.id_satuan' => ['required', 'integer'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id_kelompok' => 'Kelompok', 'id_standar_harga' => 'Komponen', 'id_akun' => 'Akun belanja', 'id_sumberdana_subkeg' => 'Sumber dana',
            'spesifikasi_komponen' => 'Spesifikasi', 'ppn_persen' => 'PPN', 'koefisien' => 'Koefisien',
            'koefisien.*.volume' => 'Volume koefisien', 'koefisien.*.id_satuan' => 'Satuan koefisien',
        ];
    }
}
