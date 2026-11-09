<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Subject;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CertificateController extends Controller
{
    public function index(Request $request, Event $event)
    {
        return Certificate::with(['registration:id,kode,nama_lengkap,asal_sekolah,subject_id,jenjang', 'registration.subject:id,nama'])
            ->whereHas('registration', function ($q) use ($event, $request) {
                $q->where('event_id', $event->id);
                if ($request->filled('subject_id')) {
                    $q->where('subject_id', $request->subject_id);
                }
                if ($request->filled('jenjang')) {
                    $q->where('jenjang', $request->jenjang);
                }
            })
            ->get()
            ->map(fn ($c) => [
                'id'             => $c->id,
                'kode'           => $c->registration->kode,
                'nama_lengkap'   => $c->registration->nama_lengkap,
                'mata_pelajaran' => $c->registration->subject?->nama,
                'jenjang'        => $c->registration->jenjang,
                'url'            => asset('storage/' . $c->file_path),
                'generated_at'   => $c->generated_at,
            ]);
    }

    // Generate sertifikat untuk rank 1-30, scoped per subject + jenjang
    public function generate(Request $request, Event $event, Subject $subject)
    {
        abort_unless($subject->event_id === $event->id, 404, 'Subject tidak ditemukan di event ini.');

        $data = $request->validate([
            'jenjang' => ['required', 'string', 'max:20'],
        ]);
        $jenjang = $data['jenjang'];

        $template = CertificateTemplate::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $jenjang)
            ->first();

        if (! $template) {
            return response()->json(['message' => 'Template sertifikat belum dibuat.'], 422);
        }

        $regs = EventRegistration::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $jenjang)
            ->whereHas('nilai', fn ($q) => $q->whereNotNull('rank')->where('rank', '<=', 30))
            ->get();

        if ($regs->isEmpty()) {
            return response()->json(['message' => 'Ranking belum dihitung.'], 422);
        }

        $disk = Storage::disk('public');
        $ext  = strtolower(pathinfo($template->file_path, PATHINFO_EXTENSION));
        $mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
        $bg   = "data:{$mime};base64," . base64_encode(file_get_contents($disk->path($template->file_path)));

        foreach ($regs as $reg) {
            $pdf  = Pdf::loadHTML($this->html($bg, $template, $reg->nama_lengkap))->setPaper('a4', 'landscape');
            $path = "certificates/{$event->id}/{$reg->kode}.pdf";

            $disk->put($path, $pdf->output());

            Certificate::updateOrCreate(
                ['registration_id' => $reg->id],
                ['template_id' => $template->id, 'file_path' => $path, 'generated_at' => now()]
            );
        }

        // hapus sertifikat peserta subject+jenjang ini yang sudah tidak masuk rank 1-30
        Certificate::whereHas('registration', fn ($q) => $q
                ->where('event_id', $event->id)
                ->where('subject_id', $subject->id)
                ->where('jenjang', $jenjang))
            ->whereNotIn('registration_id', $regs->pluck('id'))
            ->get()
            ->each(function ($c) use ($disk) {
                $disk->delete($c->file_path);
                $c->delete();
            });

        return response()->json(['message' => 'Sertifikat digenerate.', 'jumlah' => $regs->count()]);
    }

    // koordinat name_x / name_y dalam satuan pt dari pojok kiri atas (A4 landscape = 842 x 595 pt)
    private function html(string $bg, CertificateTemplate $t, string $nama): string
    {
        $nama = e($nama);

        return <<<HTML
            <html><head><meta charset="utf-8"><style>
            @page { margin: 0; }
            body { margin: 0; }
            .bg { position: absolute; left: 0; top: 0; width: 842pt; height: 595pt; }
            .nama { position: absolute; left: {$t->name_x}pt; top: {$t->name_y}pt;
                    font-family: '{$t->font_family}', sans-serif; font-size: {$t->font_size}pt; color: {$t->font_color}; }
            </style></head><body>
            <img class="bg" src="{$bg}">
            <div class="nama">{$nama}</div>
            </body></html>
            HTML;
    }
}
