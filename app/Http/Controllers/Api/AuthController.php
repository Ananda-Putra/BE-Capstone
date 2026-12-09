<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\OtpCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'phone'    => 'nullable|string|max:20',
            'otp'      => 'required|digits:6',
        ]);

        $otpRecord = OtpCode::where('email', $data['email'])
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (!$otpRecord || $otpRecord->expired_at->isPast()) {
            return response()->json([
                'message' => 'Kode OTP tidak ditemukan atau sudah kedaluwarsa.',
            ], 422);
        }

        if ($otpRecord->attempts >= 5) {
            $otpRecord->update(['used_at' => now()]);

            return response()->json([
                'message' => 'Terlalu banyak percobaan salah. Silakan minta kode OTP baru.',
            ], 422);
        }

        if (!Hash::check($data['otp'], $otpRecord->kode_hash)) {
            $otpRecord->increment('attempts');

            return response()->json([
                'message' => 'Kode OTP salah.',
            ], 422);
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

        return response()->json([
            'user'  => $user,
            'token' => $user->createToken('api')->plainTextToken,
        ], 201);
    }

    public function login (Request $request)
    {
        $data = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials'], 422);
        }

        return response()->json([
            'user' => $user,
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function logout (Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout successfully']);
    }

    public function me (Request $request)
    {
        return response()->json(['user' => $this->payload($request->user())]);
    }

    public function updateProfile (Request $request)
    {

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,' . $request->user()->id,
            'phone' => 'nullable|string|max:20',
            ]);

            $user = $request->user();
            $user->forceFill($data)->save();

        return response()->json(['user' => $this->payload($user)]);
    }

    public function payload(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'phone', 'role']);
    }

}
