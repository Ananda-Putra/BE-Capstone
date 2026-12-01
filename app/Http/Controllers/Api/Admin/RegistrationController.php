<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;

class RegistrationController extends Controller
{
    // Peserta per event, filter: ?status=lunas&q=nama/kode
    public function index(Request $request, Event $event)
    {
        $registrations = $event->registrations()
            ->with(['nilai:id,registration_id,nilai,rank', 'subject:id,nama'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->subject_id, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($request->q, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('nama_lengkap', 'like', "%{$s}%")
                ->orWhere('asal_sekolah', 'like', "%{$s}%")
                ->orWhere('kode', 'like', "%{$s}%");
            }))
            ->latest()
            ->paginate(20);

        if ($registrations->isEmpty()) {
            return $this->failed('Peserta tidak ditemukan.', 404);
        }

        return $this->success('Peserta ditemukan.', [
            'registrations' => $registrations->items(),
            'meta'          => [
                'current_page' => $registrations->currentPage(),
                'last_page'    => $registrations->lastPage(),
                'per_page'     => $registrations->perPage(),
                'total'        => $registrations->total(),
            ],
        ]);
    }
}
