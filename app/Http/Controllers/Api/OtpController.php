<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendOtpRequest;
use App\Http\Requests\VerifyOtpRequest;
use App\Mail\OtpMail;
use App\Models\OtpCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class OtpController extends Controller
{
    public function send(SendOtpRequest $request)
    {
        $validated = $request->validated();

        $email = strtolower(trim($validated['email']));

        // Cooldown 60 detik agar tidak spam kirim OTP
        $recent = OtpCode::where('email', $email)
            ->where('created_at', '>', now()->subSeconds(60))
            ->latest()
            ->first();

        if ($recent) {
            $wait = max(1, 60 - (int) $recent->created_at->diffInSeconds(now()));

            return $this->failed("Tunggu {$wait} detik sebelum meminta kode OTP baru.", 429);
        }

        // Nonaktifkan OTP lama yang belum dipakai
        OtpCode::where('email', $email)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresInMinutes = 5;

        OtpCode::create([
            'email'      => $email,
            'kode_hash'  => Hash::make($otp),
            'attempts'   => 0,
            'expired_at' => now()->addMinutes($expiresInMinutes),
        ]);

        Mail::to($email)->send(new OtpMail($otp, $expiresInMinutes));

        return $this->success('Kode OTP telah dikirim ke email Anda.', [
            'expires_in' => $expiresInMinutes * 60,
        ]);
    }

    public function verify(VerifyOtpRequest $request)
    {
        $validated = $request->validated();

        $email = strtolower(trim($validated['email']));

        $record = OtpCode::where('email', $email)
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (! $record || $record->expired_at->isPast()) {
            return $this->failed('Kode OTP tidak ditemukan atau sudah kedaluwarsa.');
        }

        if ($record->attempts >= 5) {
            $record->update(['used_at' => now()]);

            return $this->failed('Terlalu banyak percobaan salah. Silakan minta kode OTP baru.');
        }

        if (! Hash::check($validated['otp'], $record->kode_hash)) {
            $record->increment('attempts');

            return $this->failed('Kode OTP salah.');
        }

        $record->update(['used_at' => now()]);

        return $this->success('OTP berhasil diverifikasi.');
    }
}
