<?php

namespace App\Http\Requests\Admin;

use App\Models\CertificateTemplate;
use Illuminate\Foundation\Http\FormRequest;

class CertificateTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $event   = $this->route('event');
        $subject = $this->route('subject');

        $existing = CertificateTemplate::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $this->input('jenjang'))
            ->first();

        return [
            'jenjang'     => ['required', 'string', 'max:20'],
            'name_x'      => ['required', 'integer', 'min:0'],
            'name_y'      => ['required', 'integer', 'min:0'],
            'font_family' => ['required', 'regex:/^[A-Za-z0-9 \-]+$/', 'max:50'],
            'font_size'   => ['required', 'integer', 'between:8,200'],
            'font_color'  => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'file'        => [$existing ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ];
    }
}
