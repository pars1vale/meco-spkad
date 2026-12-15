<?php

namespace App\Http\Requests\Penganggaran;

use Illuminate\Foundation\Http\FormRequest;

class RenjaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $uang = ['nullable', 'numeric', 'min:0', 'max:9999999999999999'];

        return [
            // diabaikan saat ubah (unit & sub kegiatan terkunci di service)
            'id_unit' => ['required_without:id', 'nullable', 'integer'],
            'id_sub_kegiatan' => ['required_without:id', 'nullable', 'integer'],
            'waktu_pelaksanaan_start' => ['nullable', 'integer', 'between:1,12'],
            'waktu_pelaksanaan_finish' => ['nullable', 'integer', 'between:1,12'],
            'pagu_tahun_lalu' => $uang,
            'pagu_tahun_depan' => $uang,
            'pagu_2tahun_depan' => $uang,
            'lokasi' => ['present', 'array', 'max:200'],
            'lokasi.*' => ['integer'],
            'label' => ['present', 'array', 'max:50'],
            'label.*' => ['integer'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['id' => $this->route('id')]);
        foreach (['pagu_tahun_lalu', 'pagu_tahun_depan', 'pagu_2tahun_depan'] as $k) {
            if ($this->input($k) === null) {
                $this->merge([$k => 0]);
            }
        }
    }

    public function attributes(): array
    {
        return [
            'id_unit' => 'Unit', 'id_sub_kegiatan' => 'Sub kegiatan', 'waktu_pelaksanaan_start' => 'Bulan mulai',
            'waktu_pelaksanaan_finish' => 'Bulan selesai', 'pagu_tahun_lalu' => 'Pagu tahun lalu',
            'pagu_tahun_depan' => 'Prakiraan maju n+1', 'pagu_2tahun_depan' => 'Prakiraan maju n+2', 'lokasi' => 'Lokasi', 'label' => 'Label',
        ];
    }
}
