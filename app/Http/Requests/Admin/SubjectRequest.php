<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $event   = $this->route('event');
        $subject = $this->route('subject');

        $unique = Rule::unique('subjects', 'nama')
            ->where('event_id', $subject?->event_id ?? $event?->id);

        if ($subject) {
            $unique->ignore($subject->id);
        }

        return [
            'nama' => ['required', 'string', 'max:100', $unique],
        ];
    }
}
