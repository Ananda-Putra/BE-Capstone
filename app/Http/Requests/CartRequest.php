<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CartRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('cartItem');

        return ! $item || $item->user_id === $this->user()->id;
    }

    public function rules(): array
    {
        if ($this->isMethod('DELETE')) {
            return [];
        }

        $rules = [];
        if ($this->isMethod('POST')) {
            $rules['book_id'] = ['required', 'integer'];
        }
        $rules['qty'] = ['required', 'integer', 'min:1'];

        return $rules;
    }
}
