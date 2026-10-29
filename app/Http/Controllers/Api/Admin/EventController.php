<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public function index(Request $request)
    {
        return Event::withCount(['registrations as peserta_lunas' => fn ($q) => $q->where('status', 'lunas')])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(15);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(false));

        $data['slug'] = $this->uniqueSlug($data['judul']);

        if ($request->hasFile('poster')) {
            $data['poster'] = $request->file('poster')->store('posters', 'public');
        }

        return response()->json(Event::forceCreate($data), 201);
    }

    public function show(Event $event)
    {
        return $event->loadCount(['registrations as peserta_lunas' => fn ($q) => $q->where('status', 'lunas')]);
    }

    // Upload file: kirim POST + field _method=PUT (multipart tidak terbaca di PUT asli)
    public function update(Request $request, Event $event)
    {
        $data = $request->validate($this->rules(true));

        if ($request->hasFile('poster')) {
            if ($event->poster) {
                Storage::disk('public')->delete($event->poster);
            }
            $data['poster'] = $request->file('poster')->store('posters', 'public');
        }

        $event->forceFill($data)->save();

        return $event->fresh();
    }

    public function destroy(Event $event)
    {
        if ($event->registrations()->exists()) {
            return response()->json(['message' => 'Event sudah punya pendaftar, ubah status jadi "tutup" atau "selesai" saja.'], 422);
        }

        if ($event->poster) {
            Storage::disk('public')->delete($event->poster);
        }
        $event->delete();

        return response()->json(['message' => 'Event dihapus.']);
    }

    private function rules(bool $update): array
    {
        $r = $update ? 'sometimes' : 'required';

        return [
            'judul'               => [$r, 'string', 'max:255'],
            'deskripsi'           => [$r, 'string'],
            'poster'              => ['nullable', 'image', 'max:2048'],
            'harga'               => [$r, 'integer', 'min:0'],
            'pendaftaran_mulai'   => [$r, 'date'],
            'pendaftaran_selesai' => array_merge([$r, 'date'], $update ? [] : ['after:pendaftaran_mulai']),
            'tanggal_event'       => [$r, 'date'],
            'lokasi'              => [$r, 'string', 'max:255'],
            'status'              => [$r, Rule::in(['draft', 'buka', 'tutup', 'selesai'])],
        ];
    }

    private function uniqueSlug(string $judul): string
    {
        $base = Str::slug($judul) ?: 'event';
        $slug = $base;
        $i = 2;

        while (Event::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
