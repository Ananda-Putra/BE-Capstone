<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\Event;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CertificateTemplateController extends Controller
{
    public function show(Request $request, Event $event, Subject $subject)
    {
        $this->assertSubjectBelongsToEvent($event, $subject);

        $jenjang = $request->query('jenjang');

        if (! $jenjang) {
            return response()->json(['message' => 'Parameter jenjang wajib diisi.'], 422);
        }

        $t = CertificateTemplate::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $jenjang)
            ->first();

        if (! $t) {
            return response()->json(['message' => 'Template belum dibuat.'], 404);
        }

        return array_merge($t->toArray(), ['file_url' => asset('storage/' . $t->file_path)]);
    }

    // Upsert: satu template per event+subject+jenjang
    public function store(Request $request, Event $event, Subject $subject)
    {
        $this->assertSubjectBelongsToEvent($event, $subject);

        $data = $request->validate([
            'jenjang'     => ['required', 'string', 'max:20'],
            'name_x'      => ['required', 'integer', 'min:0'],
            'name_y'      => ['required', 'integer', 'min:0'],
            'font_family' => ['required', 'regex:/^[A-Za-z0-9 \-]+$/', 'max:50'],
            'font_size'   => ['required', 'integer', 'between:8,200'],
            'font_color'  => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $existing = CertificateTemplate::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $data['jenjang'])
            ->first();

        $request->validate([
            'file' => [$existing ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ]);

        $path = $existing?->file_path;

        if ($request->hasFile('file')) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            $path = $request->file('file')->store('certificate-templates', 'public');
        }

        $template = CertificateTemplate::updateOrCreate(
            [
                'event_id'   => $event->id,
                'subject_id' => $subject->id,
                'jenjang'    => $data['jenjang'],
            ],
            $data + ['file_path' => $path]
        );

        return response()->json($template, $existing ? 200 : 201);
    }

    private function assertSubjectBelongsToEvent(Event $event, Subject $subject): void
    {
        abort_unless($subject->event_id === $event->id, 404, 'Subject tidak ditemukan di event ini.');
    }
}
