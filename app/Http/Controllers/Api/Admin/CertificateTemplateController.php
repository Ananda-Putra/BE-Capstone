<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CertificateTemplateRequest;
use App\Models\CertificateTemplate;
use App\Models\Event;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CertificateTemplateController extends Controller
{
    public function show(Request $request, Event $event, Subject $subject)
    {
        if ($err = $this->assertSubjectBelongsToEvent($event, $subject)) {
            return $err;
        }

        $jenjang = $request->query('jenjang');

        if (! $jenjang) {
            return $this->failed('Parameter jenjang wajib diisi.');
        }

        $t = CertificateTemplate::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $jenjang)
            ->first();

        if (! $t) {
            return $this->failed('Template belum dibuat.', 404);
        }

        return $this->success('Template ditemukan.', array_merge($t->toArray(), ['file_url' => asset('storage/' . $t->file_path)]));
    }

    // Upsert: satu template per event+subject+jenjang
    public function store(CertificateTemplateRequest $request, Event $event, Subject $subject)
    {
        if ($err = $this->assertSubjectBelongsToEvent($event, $subject)) {
            return $err;
        }

        $data = $request->safe()->except(['file']);

        $existing = CertificateTemplate::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $data['jenjang'])
            ->first();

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

        return $this->success(
            $existing ? 'Template berhasil diperbarui.' : 'Template berhasil dibuat.',
            ['template' => $template],
            $existing ? 200 : 201
        );
    }

    private function assertSubjectBelongsToEvent(Event $event, Subject $subject): ?JsonResponse
    {
        if ($subject->event_id !== $event->id) {
            return $this->failed('Subject tidak ditemukan di event ini.', 404);
        }

        return null;
    }
}
