<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SubjectRequest;
use App\Models\Event;
use App\Models\Subject;

class SubjectController extends Controller
{
    public function index(Event $event)
    {
        $subjects = $event->subjects()
            ->withCount(['registrations as peserta_lunas' => fn ($q) => $q->where('status', 'lunas')])
            ->orderBy('nama')
            ->get();

        if ($subjects->isEmpty()) {
            return $this->failed('Mata pelajaran tidak ditemukan.', 404);
        }

        return $this->success('Mata pelajaran ditemukan.', ['subjects' => $subjects]);
    }

    public function store(SubjectRequest $request, Event $event)
    {
        $subject = $event->subjects()->create($request->validated());

        return $this->success('Mata pelajaran berhasil ditambahkan.', ['subject' => $subject], 201);
    }

    public function update(SubjectRequest $request, Subject $subject)
    {
        $subject->update($request->validated());

        return $this->success('Mata pelajaran berhasil diperbarui.', ['subject' => $subject]);
    }

    public function destroy(Subject $subject)
    {
        if ($subject->registrations()->exists()) {
            return $this->failed('Mata pelajaran ini sudah punya pendaftar, tidak bisa dihapus.');
        }

        $subject->delete();

        return $this->success('Mata pelajaran dihapus.');
    }
}
