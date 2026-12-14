<?php

namespace App\Http\Requests\Referensi;

use App\Services\Referensi\Nomenklatur\NomenklaturService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi bentuk data nomenklatur (kelima tingkat). Aturan kode-induk, masa berlaku, dan keunikan kode
 * per masa berlaku ada di NomenklaturService. Tingkat dibaca dari controller route yang sedang berjalan.
 */
class NomenklaturRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission dijaga middleware route
    }

    public function rules(): array
    {
        $d = $this->definisi();
        $rules = [
            $d['kode'] => ['required', 'string', 'max:50', 'regex:/^[0-9A-Za-z]+(\.[0-9A-Za-z]+)*$/'],
            $d['nama'] => ['required', 'string', 'max:1000'],
            'active' => ['required', 'boolean'],
            'berlaku_dari' => ['required', 'integer', 'between:2000,2100'],
            'berlaku_sampai' => ['nullable', 'integer', 'between:2000,2100'],
        ];

        if (isset($d['induk'])) {
            $tabel = (new $d['induk']['model'])->getTable();
            $rules[$d['induk']['fk']] = ['required', 'integer', "exists:$tabel,id"];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $d = $this->definisi();

        return array_filter([
            $d['kode'] => 'Kode',
            $d['nama'] => 'Nama',
            'berlaku_dari' => 'Berlaku dari',
            'berlaku_sampai' => 'Berlaku sampai',
            $d['induk']['fk'] ?? '' => $d['induk']['label'] ?? null,
        ]);
    }

    private function definisi(): array
    {
        /** @var \App\Http\Controllers\Referensi\Nomenklatur\NomenklaturController $controller */
        $controller = $this->route()->getController();

        return $controller->nomenklatur()->definisi();
    }
}
