<?php

namespace App\Http\Controllers\Api\Admin;

use App\Helpers\SlugHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EventRequest;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EventController extends Controller
{
    public function index(Request $request)
    {
        $events = Event::withCount(['registrations as peserta_lunas' => fn ($q) => $q->where('status', 'lunas')])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(15);

        if ($events->isEmpty()) {
            return $this->failed('Event tidak ditemukan.', 404);
        }

        return $this->success('Event ditemukan.', [
            'events' => $events->items(),
            'meta'   => [
                'current_page' => $events->currentPage(),
                'last_page'    => $events->lastPage(),
                'per_page'     => $events->perPage(),
                'total'        => $events->total(),
            ],
        ]);
    }

    public function store(EventRequest $request)
    {
        $data = $request->validated();

        $data['slug'] = SlugHelper::unique(Event::class, $data['judul'], 'event');

        if ($request->hasFile('poster')) {
            $data['poster'] = $request->file('poster')->store('posters', 'public');
        }

        $event = Event::forceCreate($data);

        return $this->success('Event berhasil ditambahkan.', ['event' => $event], 201);
    }

    public function show(Event $event)
    {
        $event->loadCount(['registrations as peserta_lunas' => fn ($q) => $q->where('status', 'lunas')]);

        return $this->success('Event ditemukan.', ['event' => $event]);
    }

    // Upload file: kirim POST + field _method=PUT (multipart tidak terbaca di PUT asli)
    public function update(EventRequest $request, Event $event)
    {
        $data = $request->validated();

        if ($data['judul'] !== $event->judul) {
            $data['slug'] = SlugHelper::unique(Event::class, $data['judul'], 'event');
        }

        if ($request->hasFile('poster')) {
            if ($event->poster) {
                Storage::disk('public')->delete($event->poster);
            }
            $data['poster'] = $request->file('poster')->store('posters', 'public');
        }

        $event->forceFill($data)->save();

        return $this->success('Event berhasil diperbarui.', ['event' => $event->fresh()]);
    }

    public function destroy(Event $event)
    {
        if ($event->registrations()->exists()) {
            return $this->failed('Event sudah punya pendaftar, ubah status jadi "tutup" atau "selesai" saja.');
        }

        if ($event->poster) {
            Storage::disk('public')->delete($event->poster);
        }
        $event->delete();

        return $this->success('Event dihapus.');
    }
}
