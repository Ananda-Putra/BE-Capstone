<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', 'regex:/^[\p{L} ]+$/uD'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9]{1,20}$/D'],
        ];
    }

    // OTP diperiksa setelah profil valid dan hanya saat email berubah.
    public function validatedOtp(): string
    {
        $data = $this->validate([
            'otp' => ['required', 'string', 'digits:6'],
        ], $this->messages());

        return $data['otp'];
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'Nama lengkap hanya boleh berisi huruf dan spasi.',
            'phone.regex' => 'Nomor handphone hanya boleh berisi angka (maksimal 20 digit).',
            'otp.required' => 'Masukkan kode OTP dari email lama.',
            'otp.digits' => 'Kode OTP harus terdiri dari 6 angka.',
        ];
    }
}
