<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    public function index(Event $event)
    {
        return $event->subjects()
            ->withCount(['registrations as peserta_lunas' => fn ($q) => $q->where('status', 'lunas')])
            ->orderBy('nama')
            ->get();
    }

    public function store(Request $request, Event $event)
    {
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:100',
                Rule::unique('subjects', 'nama')->where('event_id', $event->id),
            ],
        ]);

        return response()->json($event->subjects()->create($data), 201);
    }

    public function update(Request $request, Subject $subject)
    {
        $data = $request->validate([
            'nama' => [
                'required', 'string', 'max:100',
                Rule::unique('subjects', 'nama')
                    ->where('event_id', $subject->event_id)
                    ->ignore($subject->id),
            ],
        ]);

        $subject->update($data);

        return $subject;
    }

    public function destroy(Subject $subject)
    {
        if ($subject->registrations()->exists()) {
            return response()->json(['message' => 'Mata pelajaran ini sudah punya pendaftar, tidak bisa dihapus.'], 422);
        }

        $subject->delete();

        return response()->json(['message' => 'Mata pelajaran dihapus.']);
    }
}
