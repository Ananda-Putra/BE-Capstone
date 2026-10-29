<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventRegistration;
use Illuminate\Http\Request;

class JuaraController extends Controller
{
    // Menu Juara: peserta rank 1-30 yang sertifikatnya sudah digenerate
    public function index(Request $request)
    {
        $request->validate(['event_id' => ['sometimes', 'integer']]);

        return EventRegistration::with(['nilai:id,registration_id,nilai,rank', 'event:id,judul,slug'])
            ->whereHas('certificate')
            ->when($request->event_id, fn ($q, $id) => $q->where('event_id', $id))
            ->get()
            ->sortBy(fn ($r) => [$r->event_id, $r->nilai->rank])
            ->values()
            ->map(fn ($r) => [
                'event'        => $r->event->only(['id', 'judul', 'slug']),
                'rank'         => $r->nilai->rank,
                'nilai'        => $r->nilai->nilai,
                'nama_lengkap' => $r->nama_lengkap,
                'asal_sekolah' => $r->asal_sekolah,
                'jenjang'      => $r->jenjang,
            ]);
    }
}
