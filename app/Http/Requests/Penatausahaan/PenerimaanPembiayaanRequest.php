<?php

namespace App\Http\Requests\Penatausahaan;

use Illuminate\Foundation\Http\FormRequest;

/** PB01 Penerimaan Pembiayaan. Aturan bisnis (rekening, tanggal, RKUD) di PenerimaanPembiayaanService::siapkan(). */
class PenerimaanPembiayaanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_dpa_rincian' => ['required', 'integer'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'id_rkud' => ['required', 'integer'],
            'no_ref_bank' => ['nullable', 'string', 'max:100'],
            'nilai' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'uraian' => ['required', 'string', 'max:2000'],
            'dasar_jenis' => ['required', 'string', 'max:100'],
            'dasar_nomor' => ['required', 'string', 'max:100'],
            'dasar_tanggal' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return ['id_dpa_rincian' => 'Rekening', 'tanggal' => 'Tanggal diterima', 'id_rkud' => 'RKUD penerima', 'no_ref_bank' => 'No. referensi bank',
            'nilai' => 'Nilai', 'uraian' => 'Uraian', 'dasar_jenis' => 'Jenis dokumen dasar', 'dasar_nomor' => 'Nomor dokumen dasar', 'dasar_tanggal' => 'Tanggal dokumen dasar'];
    }
}
