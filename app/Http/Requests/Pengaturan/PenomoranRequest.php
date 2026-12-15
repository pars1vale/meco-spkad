<?php

namespace App\Http\Requests\Pengaturan;

use App\Services\Sistem\PenomoranService;
use App\Services\Sistem\PenomoranTemplateService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PenomoranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // diabaikan saat ubah (dikunci di service)
            'jenis_dokumen' => [Rule::requiredIf($this->route('id') === null), Rule::in(array_keys(PenomoranTemplateService::JENIS))],
            'format_nomor' => ['required', 'string', 'max:150', function ($attr, $nilai, $gagal) {
                if (is_string($nilai) && ($pesan = PenomoranService::validasiFormat($nilai))) {
                    $gagal($pesan);
                }
            }],
            'panjang_urut' => ['required', 'integer', 'between:1,10'],
            'cakupan' => ['required', Rule::in(array_keys(PenomoranTemplateService::CAKUPAN))],
            'reset_periode' => ['required', Rule::in(array_keys(PenomoranTemplateService::RESET))],
            'diberikan_saat' => ['required', Rule::in(array_keys(PenomoranTemplateService::DIBERIKAN))],
        ];
    }

    public function attributes(): array
    {
        return [
            'jenis_dokumen' => 'Jenis dokumen', 'format_nomor' => 'Format nomor', 'panjang_urut' => 'Panjang nomor urut',
            'cakupan' => 'Cakupan', 'reset_periode' => 'Reset periode', 'diberikan_saat' => 'Nomor diberikan',
        ];
    }
}
