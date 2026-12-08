<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CertificateGenerateRequest;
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
        $certificates = Certificate::with(['registration:id,kode,nama_lengkap,asal_sekolah,subject_id,jenjang', 'registration.subject:id,nama'])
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

        if ($certificates->isEmpty()) {
            return $this->failed('Sertifikat tidak ditemukan.', 404);
        }

        return $this->success('Sertifikat ditemukan.', ['certificates' => $certificates]);
    }

    // Generate sertifikat untuk rank 1-30, scoped per subject + jenjang
    public function generate(CertificateGenerateRequest $request, Event $event, Subject $subject)
    {
        if ($subject->event_id !== $event->id) {
            return $this->failed('Subject tidak ditemukan di event ini.', 404);
        }

        $jenjang = $request->validated('jenjang');

        $template = CertificateTemplate::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $jenjang)
            ->first();

        if (! $template) {
            return $this->failed('Template sertifikat belum dibuat.');
        }

        $regs = EventRegistration::where('event_id', $event->id)
            ->where('subject_id', $subject->id)
            ->where('jenjang', $jenjang)
            ->whereHas('nilai', fn ($q) => $q->whereNotNull('rank')->where('rank', '<=', 30))
            ->get();

        if ($regs->isEmpty()) {
            return $this->failed('Ranking belum dihitung.');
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

        return $this->success('Sertifikat berhasil digenerate.', ['jumlah' => $regs->count()]);
    }

    private function html(string $bg, CertificateTemplate $t, string $nama): string
    {
        $nama = e($nama);
        $left = $t->name_x - 400;

        return <<<HTML
            <html><head><meta charset="utf-8"><style>
            @page { margin: 0; }
            body { margin: 0; }
            .bg { position: absolute; left: 0; top: 0; width: 842pt; height: 595pt; }
            .nama { position: absolute; left: {$left}pt; top: {$t->name_y}pt; width: 800pt; text-align: center;
                    font-family: '{$t->font_family}', sans-serif; font-size: {$t->font_size}pt; color: {$t->font_color};
                    line-height: 1; white-space: nowrap; }
            </style></head><body>
            <img class="bg" src="{$bg}">
            <div class="nama">{$nama}</div>
            </body></html>
            HTML;
    }
}
