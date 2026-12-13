<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\JuaraRequest;
use App\Models\EventRegistration;

class JuaraController extends Controller
{
    // Filter: ?event_id=&subject_id=
    public function index(JuaraRequest $request)
    {
        $filters = $request->validated();

        $juara = EventRegistration::with([
                'nilai:id,registration_id,nilai,rank',
                'event:id,judul,slug',
                'subject:id,nama',
            ])
            ->whereHas('certificate')
            ->when($filters['event_id'] ?? null, fn ($q, $id) => $q->where('event_id', $id))
            ->when($filters['subject_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
            ->get()
            ->sortBy(fn ($r) => [$r->event_id, $r->subject_id, $r->nilai->rank])
            ->values()
            ->map(fn ($r) => [
                'event'          => $r->event->only(['id', 'judul', 'slug']),
                'mata_pelajaran' => $r->subject?->nama,
                'rank'           => $r->nilai->rank,
                'nilai'          => $r->nilai->nilai,
                'nama_lengkap'   => $r->nama_lengkap,
                'asal_sekolah'   => $r->asal_sekolah,
                'jenjang'        => $r->jenjang,
            ]);

        return $this->success('Daftar juara ditemukan.', ['juara' => $juara]);
    }
}
