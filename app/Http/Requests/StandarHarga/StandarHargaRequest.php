<?php

namespace App\Http\Requests\StandarHarga;

use App\Services\StandarHarga\StandarHargaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StandarHargaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_kel_standar_harga' => ['required', 'integer', 'exists:kelompok_standar_harga,id'],
            'tipe_standar_harga' => ['required', Rule::in(array_keys(StandarHargaService::TIPE))],
            'kode_standar_harga' => ['nullable', 'string', 'max:50', 'regex:/^\d+(\.\d+)*$/'],
            'nama_standar_harga' => ['required', 'string', 'max:1000'],
            'id_satuan' => ['required', 'integer', 'exists:satuan,id'],
            'harga' => ['required', 'numeric', 'min:0', 'max:9999999999999999'],
            'spesifikasi' => ['nullable', 'string', 'max:2000'],
            'jenis_produk' => ['nullable', 'string', 'max:100'],
            'tkdn' => ['nullable', 'numeric', 'between:0,100'],
            'is_pdn' => ['required', 'boolean'],
            'ket_teks' => ['nullable', 'string', 'max:2000'],
            'active' => ['required', 'boolean'],
            'rekening' => ['present', 'array', 'max:200'],
            'rekening.*' => ['integer'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id_kel_standar_harga' => 'Kelompok', 'tipe_standar_harga' => 'Tipe', 'kode_standar_harga' => 'Kode',
            'nama_standar_harga' => 'Nama', 'id_satuan' => 'Satuan', 'harga' => 'Harga', 'tkdn' => 'TKDN',
            'jenis_produk' => 'Jenis produk', 'ket_teks' => 'Keterangan', 'rekening' => 'Rekening belanja',
        ];
    }
}
