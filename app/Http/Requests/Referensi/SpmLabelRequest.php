<?php

namespace App\Http\Requests\Referensi;

use Illuminate\Foundation\Http\FormRequest;

class SpmLabelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'abjad_spm' => ['required', 'string', 'max:10'],
            'spm_teks' => ['required', 'string', 'max:2000'],
            'kode_layanan' => ['required', 'string', 'max:50'],
            'layanan_teks' => ['required', 'string', 'max:2000'],
            'dashuk_teks' => ['nullable', 'string', 'max:2000'],
            'set_prov' => ['required', 'boolean'],
            'is_kab_kota' => ['required', 'boolean'],
            'active' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['abjad_spm' => 'Abjad SPM', 'spm_teks' => 'Bidang SPM', 'kode_layanan' => 'Kode layanan', 'layanan_teks' => 'Jenis layanan', 'dashuk_teks' => 'Dasar hukum'];
    }
}
