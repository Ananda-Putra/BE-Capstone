<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $update = $this->isMethod('put');
        $r = $update ? 'sometimes' : 'required';

        return [
            'judul'               => [$r, 'string', 'max:255'],
            'deskripsi'           => [$r, 'string'],
            'poster'              => ['nullable', 'image', 'max:2048'],
            'harga'               => [$r, 'integer', 'min:0'],
            'pendaftaran_mulai'   => [$r, 'date'],
            'pendaftaran_selesai' => array_merge([$r, 'date'], $update ? [] : ['after:pendaftaran_mulai']),
            'tanggal_event'       => [$r, 'date'],
            'lokasi'              => [$r, 'string', 'max:255'],
            'status'              => [$r, Rule::in(['draft', 'buka', 'tutup', 'selesai'])],
        ];
    }
}
