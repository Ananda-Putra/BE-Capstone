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
        if ($registration->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

        $cert = $registration->certificate;
        if (! $cert || ! Storage::disk('public')->exists($cert->file_path)) {
            return $this->failed('Sertifikat belum tersedia.', 404);
        }

        return Storage::disk('public')->download($cert->file_path, "Sertifikat-{$registration->kode}.pdf");
    }
}
