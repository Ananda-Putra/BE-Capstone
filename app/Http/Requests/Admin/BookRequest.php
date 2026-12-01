<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }


    protected function prepareForValidation(): void
    {
        if ($this->has('is_active')) {

            $this->merge([
                'is_active' => $this->boolean('is_active'),
            ]);
        }
    }
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $r = $this->isMethod('PUT') ? 'sometimes' : 'required';

        return [
            'judul'     => [$r, 'string', 'max:255'],
            'penulis'   => [$r, 'string', 'max:255'],
            'deskripsi' => [$r, 'string'],
            'cover'     => ['nullable', 'image', 'max:2048'],
            'harga'     => [$r, 'integer', 'min:0'],
            'stok'      => [$r, 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
