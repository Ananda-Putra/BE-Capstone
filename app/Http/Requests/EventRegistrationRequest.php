<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventRegistrationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'subject_id'     => [
                'required', 'integer',
                Rule::exists('subjects', 'id')->where('event_id', $this->route('event')->id),
            ],
            'nama_lengkap'   => ['required', 'string', 'max:255'],
            'asal_sekolah'   => ['required', 'string', 'max:255'],
            'nama_orang_tua' => ['required', 'string', 'max:255'],
            'jenjang'        => ['required', 'string', 'max:50'],
            'no_whatsapp'    => ['required', 'regex:/^628\d{7,12}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'subject_id.exists' => 'Mata pelajaran tidak valid untuk event ini.',
            'no_whatsapp.regex' => 'Nomor WhatsApp harus diawali 628, contoh: 6281234567890.',
        ];
    }
}
