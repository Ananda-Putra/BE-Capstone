<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RankingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $event = $this->route('event');

        return [
            'subject_id' => [
                'required', 'integer',
                Rule::exists('subjects', 'id')->where('event_id', $event->id),
            ],
        ];
    }
}
