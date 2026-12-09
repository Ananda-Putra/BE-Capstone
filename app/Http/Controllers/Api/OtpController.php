<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Models\OtpCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class OtpController extends Controller
{
    public function send(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));

        // Cooldown 60 detik agar tidak spam kirim OTP
        $recent = OtpCode::where('email', $email)
            ->where('created_at', '>', now()->subSeconds(60))
            ->latest()
            ->first();

        if ($recent) {
            $wait = max(1, 60 - (int) $recent->created_at->diffInSeconds(now()));

            return response()->json([
                'message' => "Tunggu {$wait} detik sebelum meminta kode OTP baru.",
            ], 429);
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

        return response()->json([
            'message'    => 'Kode OTP telah dikirim ke email Anda.',
            'expires_in' => $expiresInMinutes * 60,
        ]);
    }

    public function verify(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'otp'   => ['required', 'digits:6'],
        ]);

        $email = strtolower(trim($validated['email']));

        $record = OtpCode::where('email', $email)
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (! $record || $record->expired_at->isPast()) {
            return response()->json([
                'message' => 'Kode OTP tidak ditemukan atau sudah kedaluwarsa.',
            ], 422);
        }

        if ($record->attempts >= 5) {
            $record->update(['used_at' => now()]);

            return response()->json([
                'message' => 'Terlalu banyak percobaan salah. Silakan minta kode OTP baru.',
            ], 422);
        }

        if (! Hash::check($validated['otp'], $record->kode_hash)) {
            $record->increment('attempts');

            return response()->json([
                'message' => 'Kode OTP salah.',
            ], 422);
        }

        $record->update(['used_at' => now()]);

        return response()->json([
            'message' => 'OTP berhasil diverifikasi.',
        ]);
    }
}
