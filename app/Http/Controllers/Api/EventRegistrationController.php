<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventRegistrationRequest;
use App\Models\Event;
use App\Models\EventRegistration;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventRegistrationController extends Controller
{
    // Riwayat Pendaftaran
    public function index(Request $request)
    {
        $registrations = EventRegistration::with('event', 'subject')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return $this->success('Riwayat pendaftaran ditemukan.', [
            'registrations' => $registrations->items(),
            'meta' => Arr::except($registrations->toArray(), 'data'),
        ]);
    }

    public function show(Request $request, EventRegistration $registration)
    {
        if ($registration->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

        return $this->success('Pendaftaran ditemukan.', ['registration' => $registration->load('event', 'subject')]);
    }

    public function store(EventRegistrationRequest $request, Event $event)
    {
        $form = $request->validated();

        $dibuka = $event->status === 'buka'
            && now()->between(Carbon::parse($event->pendaftaran_mulai), Carbon::parse($event->pendaftaran_selesai));

        if (! $dibuka) {
            return $this->failed('Pendaftaran event ini sedang tidak dibuka.');
        }

        $user = $request->user();

        return DB::transaction(function () use ($user, $event, $form) {
            $reg = EventRegistration::where('user_id', $user->id)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->first();

            if ($reg) {
                if ($reg->status === 'lunas') {
                    return $this->failed('Kamu sudah terdaftar di event ini.', 409);
                }

                if ($reg->status === 'menunggu_bayar' && Carbon::parse($reg->expired_at)->isFuture()) {
                    return $this->failed('Pendaftaran kamu masih menunggu pembayaran.', 409, [
                        'registration' => $reg->load('event'),
                    ]);
                }

                // batal / kadaluarsa: pakai ulang baris yang sama
                $reg->forceFill($form + [
                    'status'     => 'menunggu_bayar',
                    'expired_at' => now()->addHours(2),
                    'paid_at'    => null,
                ])->save();

                return $this->success('Pendaftaran berhasil diperbarui.', ['registration' => $reg->load('event')]);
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

            return $this->success('Pendaftaran berhasil dibuat.', ['registration' => $reg->load('event')], 201);
        });
    }
}
