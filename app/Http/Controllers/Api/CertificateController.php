<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CertificateController extends Controller
{
    public function download(Request $request, EventRegistration $registration)
    {
        abort_unless($registration->user_id === $request->user()->id, 403);

        $cert = $registration->certificate;
        abort_unless($cert && Storage::disk('public')->exists($cert->file_path), 404, 'Sertifikat belum tersedia.');

        return Storage::disk('public')->download($cert->file_path, "Sertifikat-{$registration->kode}.pdf");
    }
}
