<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EventRegistrationController extends Controller
{
    // Riwayat Pendaftaran
    public function index(Request $request)
    {
        return EventRegistration::with('event', 'subject')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);
    }

    public function show(Request $request, EventRegistration $registration)
    {
        abort_unless($registration->user_id === $request->user()->id, 403);

        return $registration->load('event', 'subject');
    }

    public function store(Request $request, Event $event)
    {
        $form = $request->validate([
            'subject_id'     => [
                'required', 'integer',
                Rule::exists('subjects', 'id')->where('event_id', $event->id),
            ],
            'nama_lengkap'   => ['required', 'string', 'max:255'],
            'asal_sekolah'   => ['required', 'string', 'max:255'],
            'nama_orang_tua' => ['required', 'string', 'max:255'],
            'jenjang'        => ['required', 'string', 'max:50'],
            'no_whatsapp'    => ['required', 'regex:/^628\d{7,12}$/'],
        ], [
            'subject_id.exists' => 'Mata pelajaran tidak valid untuk event ini.',
            'no_whatsapp.regex' => 'Nomor WhatsApp harus diawali 628, contoh: 6281234567890.',
        ]);

        $dibuka = $event->status === 'buka'
            && now()->between(Carbon::parse($event->pendaftaran_mulai), Carbon::parse($event->pendaftaran_selesai));

        if (! $dibuka) {
            return response()->json(['message' => 'Pendaftaran event ini sedang tidak dibuka.'], 422);
        }

        $user = $request->user();

        return DB::transaction(function () use ($user, $event, $form) {
            $reg = EventRegistration::where('user_id', $user->id)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->first();

            if ($reg) {
                if ($reg->status === 'lunas') {
                    return response()->json(['message' => 'Kamu sudah terdaftar di event ini.'], 409);
                }

                if ($reg->status === 'menunggu_bayar' && Carbon::parse($reg->expired_at)->isFuture()) {
                    return response()->json([
                        'message' => 'Pendaftaran kamu masih menunggu pembayaran.',
                        'data'    => $reg->load('event'),
                    ], 409);
                }

                // batal / kadaluarsa: pakai ulang baris yang sama
                $reg->forceFill($form + [
                    'status'     => 'menunggu_bayar',
                    'expired_at' => now()->addHours(2),
                    'paid_at'    => null,
                ])->save();

                return response()->json($reg->load('event'), 200);
            }

            $reg = (new EventRegistration)->forceFill($form + [
                'kode'       => 'TMP-' . Str::random(12),
                'user_id'    => $user->id,
                'event_id'   => $event->id,
                'status'     => 'menunggu_bayar',
                'expired_at' => now()->addHours(2),
            ]);
            $reg->save();

            $reg->forceFill(['kode' => 'REG-' . str_pad($reg->id, 3, '0', STR_PAD_LEFT)])->save();

            return response()->json($reg->load('event'), 201);
        });
    }
}
