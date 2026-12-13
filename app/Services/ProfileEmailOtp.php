<?php

namespace App\Services;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class ProfileEmailOtp
{
    private const MINUTES = 5;

    public function send(User $user, string $email): JsonResponse
    {
        $key = "profile-email:{$user->id}";
        $cooldown = "$key:cooldown";
        if (! Cache::add($cooldown, now()->timestamp + 60, 60)) {
            $wait = max(1, Cache::get($cooldown) - now()->timestamp);

            return response()->json([
                'message' => "Tunggu {$wait} detik sebelum meminta kode baru.",
                'data' => ['retry_after' => $wait],
            ], 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expires = now()->addMinutes(self::MINUTES);
        Cache::put($key, [
            'from' => $user->email, 'to' => $email, 'hash' => Hash::make($code),
            'attempts' => 0, 'expires' => $expires,
        ], $expires);

        try {
            Mail::to($user->email)->send(new OtpMail($code, self::MINUTES, $email));
        } catch (\Throwable $e) {
            Cache::forget($key);
            Cache::forget($cooldown);
            report($e);

            return response()->json(['message' => 'Gagal mengirim OTP. Silakan coba lagi.'], 503);
        }

        return response()->json(['message' => 'Kode OTP telah dikirim ke email lama.']);
    }

    public function consume(User $user, string $email, string $code): void
    {
        $key = "profile-email:{$user->id}";
        Cache::lock("$key:lock", 10)->block(3, function () use ($key, $user, $email, $code) {
            $record = Cache::get($key);
            if (! $record || $record['from'] !== $user->email || $record['to'] !== $email
                || $record['expires']->isPast()) {
                throw ValidationException::withMessages(['otp' => 'Kode tidak berlaku untuk email ini atau sudah kedaluwarsa.']);
            }

            if (! Hash::check($code, $record['hash'])) {
                if (++$record['attempts'] >= 5) {
                    Cache::forget($key);
                    throw ValidationException::withMessages(['otp' => 'Terlalu banyak percobaan. Minta kode OTP baru.']);
                }
                Cache::put($key, $record, $record['expires']);
                throw ValidationException::withMessages(['otp' => 'Kode OTP salah.']);
            }

            Cache::forget($key);
        });
    }
}
