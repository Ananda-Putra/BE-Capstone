<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Carbon\Carbon;

class EventController extends Controller
{
    public function index()
    {
        return Event::with('subjects:id,event_id,nama')
            ->where('status', '!=', 'draft')
            ->orderByDesc('tanggal_event')
            ->paginate(10)
            ->through(fn ($e) => $this->payload($e));
    }

    public function show(Event $event)
    {
        abort_if($event->status === 'draft', 404);

        $event->load('subjects:id,event_id,nama');

        return $this->payload($event);
    }

    private function payload(Event $e): array
    {
        $dibuka = $e->status === 'buka'
            && now()->between(Carbon::parse($e->pendaftaran_mulai), Carbon::parse($e->pendaftaran_selesai));

        return array_merge($e->toArray(), [
            'poster_url'  => $e->poster ? asset('storage/' . $e->poster) : null,
            'bisa_daftar' => $dibuka,
        ]);
    }
}
