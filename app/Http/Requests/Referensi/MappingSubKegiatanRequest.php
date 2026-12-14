<?php

namespace App\Http\Requests\Referensi;

use App\Http\Controllers\Referensi\MappingSubKegiatanController;
use Illuminate\Foundation\Http\FormRequest;

/** Dipakai kedua halaman mapping; kolom label dibaca dari controller route yang berjalan. */
class MappingSubKegiatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            $this->kolomLabel() => ['required', 'integer'],
            'id_sub_kegiatan' => ['required', 'integer'],
            'active' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [$this->kolomLabel() => 'Label', 'id_sub_kegiatan' => 'Sub kegiatan'];
    }

    private function kolomLabel(): string
    {
        /** @var MappingSubKegiatanController $controller */
        $controller = $this->route()->getController();

        return $controller->mapping()->kolomLabel();
    }
}
