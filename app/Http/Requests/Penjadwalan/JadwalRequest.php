<?php

namespace App\Http\Requests\Penjadwalan;

use App\Services\Penjadwalan\JadwalService;
use Illuminate\Foundation\Http\FormRequest;

class JadwalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $flag = $this->isMethod('post') ? [] : array_fill_keys(array_keys(JadwalService::FLAG), ['required', 'boolean']);

        return [
            'id_tahap' => ['required', 'integer', 'exists:tahap,id'],
            'id_sub_tahap' => ['nullable', 'integer', 'exists:sub_tahap,id'],
            'id_periode_rpjmd' => ['nullable', 'integer', 'exists:periode_rpjmd,id'],
            'id_jadwal_sumber' => ['nullable', 'integer'],
            'nama_jadwal' => ['required', 'string', 'max:255'],
            'metode_penyusunan' => ['nullable', 'string', 'max:50'],
            'waktu_mulai' => ['required', 'date'],
            'waktu_selesai' => ['required', 'date', 'after:waktu_mulai'],
        ] + $flag;
    }

    public function attributes(): array
    {
        return [
            'id_tahap' => 'Tahap', 'id_sub_tahap' => 'Sub tahap', 'id_periode_rpjmd' => 'Periode RPJMD', 'id_jadwal_sumber' => 'Jadwal sumber',
            'nama_jadwal' => 'Nama jadwal', 'metode_penyusunan' => 'Metode penyusunan', 'waktu_mulai' => 'Waktu mulai', 'waktu_selesai' => 'Waktu selesai',
        ] + JadwalService::FLAG;
    }
}
