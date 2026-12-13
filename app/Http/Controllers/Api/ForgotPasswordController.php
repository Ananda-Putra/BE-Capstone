<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class ForgotPasswordController extends Controller
{
    public function sendOtp(ForgotPasswordRequest $request)
    {
        $data = $request->validated();

        $email = strtolower(trim($data['email']));
        $cooldownKey = "reset_otp_cooldown:{$email}";

        if (Cache::has($cooldownKey)) {
            $seconds = Cache::get($cooldownKey) - now()->timestamp;
            if ($seconds > 0) {
                return $this->failed("Tunggu {$seconds} detik sebelum meminta kode OTP baru.", 429);
            }
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Cache::put("reset_otp:{$email}", Hash::make($otp), now()->addMinutes(5));
        Cache::put($cooldownKey, now()->addSeconds(60)->timestamp, now()->addSeconds(60));

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; padding: 24px; border: 1px solid #e5e7eb; border-radius: 8px;'>
                <h2 style='margin-top: 0; color: #1c1236;'>Reset Kata Sandi</h2>
                <p>Gunakan kode OTP berikut untuk mengatur ulang kata sandi akun Anda:</p>
                <div style='margin: 20px 0; padding: 14px; background: #f9fafb; border: 1px dashed #9e1c4e; text-align: center; font-size: 28px; font-weight: bold; letter-spacing: 6px; color: #1c1236;'>
                    {$otp}
                </div>
                <p style='font-size: 13px; color: #6b7280;'>Kode berlaku selama 5 menit. Abaikan email ini jika Anda tidak meminta reset kata sandi.</p>
            </div>
        ";

        Mail::html($html, function ($message) use ($email) {
            $message->to($email)->subject('Kode OTP Reset Kata Sandi');
        });

        return $this->success('Kode OTP 6 digit telah dikirim ke email Anda.');
    }

    public function resetPassword(ResetPasswordRequest $request)
    {
        $data = $request->validated();

        $email = strtolower(trim($data['email']));
        $cacheKey = "reset_otp:{$email}";
        $hashedOtp = Cache::get($cacheKey);

        if (! $hashedOtp || ! Hash::check($data['otp'], $hashedOtp)) {
            return $this->failed('Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill([
            'password' => Hash::make($data['password']),
        ])->save();

        // Hapus OTP agar tidak bisa dipakai ulang & cabut sesi token lama
        Cache::forget($cacheKey);
        Cache::forget("reset_otp_cooldown:{$email}");
        $user->tokens()->delete();

        return $this->success('Kata sandi berhasil diperbarui. Silakan masuk dengan kata sandi baru.');
    }
}
