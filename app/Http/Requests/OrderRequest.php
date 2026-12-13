<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'address_id'      => ['required', 'integer'],
            'book_id'         => ['required_without:cart_item_ids', 'integer', 'exists:books,id'],
            'qty'             => ['required_with:book_id', 'integer', 'min:1'],
            'cart_item_ids'   => ['required_without:book_id', 'array', 'min:1'],
            'cart_item_ids.*' => ['integer'],
        ];
    }
}
