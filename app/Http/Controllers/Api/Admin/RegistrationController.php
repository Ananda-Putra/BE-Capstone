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
        return $event->registrations()
            ->with('nilai:id,registration_id,nilai,rank')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->q, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('nama_lengkap', 'like', "%{$s}%")
                  ->orWhere('asal_sekolah', 'like', "%{$s}%")
                  ->orWhere('kode', 'like', "%{$s}%");
            }))
            ->latest()
            ->paginate(20);
    }
}
