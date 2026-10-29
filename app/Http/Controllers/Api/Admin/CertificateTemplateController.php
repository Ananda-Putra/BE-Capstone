<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CertificateTemplateController extends Controller
{
    public function show(Event $event)
    {
        $t = CertificateTemplate::where('event_id', $event->id)->first();

        if (! $t) {
            return response()->json(['message' => 'Template belum dibuat.'], 404);
        }

        return array_merge($t->toArray(), ['file_url' => asset('storage/' . $t->file_path)]);
    }

    // Upsert: satu template per event
    public function store(Request $request, Event $event)
    {
        $existing = CertificateTemplate::where('event_id', $event->id)->first();

        $data = $request->validate([
            'file'        => [$existing ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
            'name_x'      => ['required', 'integer', 'min:0'],
            'name_y'      => ['required', 'integer', 'min:0'],
            'font_family' => ['required', 'regex:/^[A-Za-z0-9 \-]+$/', 'max:50'],
            'font_size'   => ['required', 'integer', 'between:8,200'],
            'font_color'  => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $path = $existing?->file_path;

        if ($request->hasFile('file')) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            $path = $request->file('file')->store('certificate-templates', 'public');
        }

        unset($data['file']);

        $template = CertificateTemplate::updateOrCreate(
            ['event_id' => $event->id],
            $data + ['file_path' => $path]
        );

        return response()->json($template, $existing ? 200 : 201);
    }
}
