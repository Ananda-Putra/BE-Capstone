<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JuaraRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'event_id'   => ['sometimes', 'integer'],
            'subject_id' => ['sometimes', 'integer'],
        ];
    }
}
