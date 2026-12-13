<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\ProfileEmailOtpRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\ProfileEmailOtp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $data = $request->validated();

        $otpRecord = OtpCode::where('email', $data['email'])
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (!$otpRecord || $otpRecord->expired_at->isPast()) {
            return $this->failed('Kode OTP tidak ditemukan atau sudah kedaluwarsa.');
        }

        if ($otpRecord->attempts >= 5) {
            $otpRecord->update(['used_at' => now()]);

            return $this->failed('Terlalu banyak percobaan salah. Silakan minta kode OTP baru.');
        }

        if (!Hash::check($data['otp'], $otpRecord->kode_hash)) {
            $otpRecord->increment('attempts');

            return $this->failed('Kode OTP salah.');
        }

        $otpRecord->update(['used_at' => now()]);

        $user = (new User)->forceFill([
            'name'              => $data['name'],
            'email'             => $data['email'],
            'password'          => Hash::make($data['password']),
            'phone'             => $data['phone'] ?? null,
            'role'              => 'user',
            'email_verified_at' => now(),
        ]);
        $user->save();

        return $this->success('Registrasi berhasil.', [
            'user'  => $user,
            'token' => $user->createToken('api')->plainTextToken,
        ], 201);
    }

    public function login(LoginRequest $request)
    {
        $data = $request->validated();

        $user = User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return $this->failed('Invalid credentials');
        }

        return $this->success('Login berhasil.', [
            'user' => $user,
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return $this->success('Logout successfully');
    }

    public function me(Request $request)
    {
        return $this->success('Profil ditemukan.', ['user' => $this->payload($request->user())]);
    }

    public function sendEmailOtp(ProfileEmailOtpRequest $request, ProfileEmailOtp $otp)
    {
        $user = $request->user();
        $data = $request->validated();
        $email = strtolower($data['email']);
        if ($email === strtolower($user->email) || User::where('email', $email)->exists()) {
            return $this->failed('Gunakan email baru yang belum terdaftar.');
        }

        $response = $otp->send($user, $email);
        $payload = $response->getData(true);

        return $response->isSuccessful()
            ? $this->success($payload['message'])
            : $this->failed($payload['message'], $response->getStatusCode(), $payload['data'] ?? []);
    }

    public function updateProfile(UpdateProfileRequest $request, ProfileEmailOtp $otp)
    {
        $user = $request->user();
        $data = $request->validated();

        $email = strtolower($data['email'] ?? $user->email);
        unset($data['email']);
        if ($email !== strtolower($user->email)) {
            $code = $request->validatedOtp();
            if (User::where('email', $email)->exists()) {
                return $this->failed('Email sudah terdaftar.');
            }
            $otp->consume($user, $email, $code);
            $data['email'] = $email;
            // Persetujuan berasal dari email lama, bukan verifikasi kotak masuk baru.
            $data['email_verified_at'] = null;
        }

        $user->forceFill($data)->save();

        return $this->success('Profil berhasil diperbarui.', ['user' => $this->payload($user)]);
    }

    public function payload(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'phone', 'role']);
    }
}
