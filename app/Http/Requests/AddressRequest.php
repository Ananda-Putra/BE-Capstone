<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $address = $this->route('address');

        return ! $address || $address->user_id === $this->user()->id;
    }

    public function rules(): array
    {
        if (! in_array($this->route()->getActionMethod(), ['store', 'update'], true)) {
            return [];
        }

        return [
            'label'          => ['required', 'string', 'max:50'],
            'penerima'       => ['required', 'string', 'max:255', 'regex:/^[A-Za-z\s]+$/'],
            'no_hp'          => ['required', 'string', 'regex:/^[0-9]{10,15}$/'],
            'provinsi'       => ['required', 'string', 'max:100', 'regex:/^[A-Za-z\s]+$/'],
            'kota'           => ['required', 'string', 'max:100', 'regex:/^[A-Za-z\s]+$/'],
            'kecamatan'      => ['required', 'string', 'max:100', 'regex:/^[A-Za-z\s]+$/'],
            'kode_pos'       => ['required', 'string', 'regex:/^[0-9]{5}$/'],
            'alamat_lengkap' => ['required', 'string', 'max:500'],
            'is_default'     => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'penerima.regex'  => 'Nama penerima hanya boleh berisi huruf dan spasi.',
            'no_hp.regex'     => 'No. telepon hanya boleh berisi angka (10–15 digit).',
            'provinsi.regex'  => 'Provinsi hanya boleh berisi huruf dan spasi.',
            'kota.regex'      => 'Kota/Kabupaten hanya boleh berisi huruf dan spasi.',
            'kecamatan.regex' => 'Kecamatan hanya boleh berisi huruf dan spasi.',
            'kode_pos.regex'  => 'Kode pos harus berisi tepat 5 digit angka.',
        ];
    }
}
