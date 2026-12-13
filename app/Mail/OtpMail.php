<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $otp,
        public int $expiresInMinutes = 5,
        public ?string $newEmail = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->newEmail ? 'Persetujuan perubahan email akun' : 'Kode Verifikasi OTP Anda',
        );
    }

    public function content(): Content
    {
        $instruction = $this->newEmail
            ? 'Gunakan kode ini untuk menyetujui perubahan email akun ke <strong>' . e($this->newEmail) . '</strong>. Jika Anda tidak meminta perubahan ini, abaikan pesan dan jangan bagikan kode.'
            : 'Gunakan kode berikut untuk menyelesaikan pendaftaran akun Anda.';

        return new Content(
            htmlString: "
                <div style='font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; padding: 24px; border: 1px solid #e5e7eb; border-radius: 8px;'>
                    <h2 style='margin-top: 0; color: #1c1236;'>Kode Verifikasi OTP</h2>
                    <p>{$instruction}</p>
                    <div style='margin: 20px 0; padding: 14px; background: #f9fafb; border: 1px dashed #9e1c4e; text-align: center; font-size: 28px; font-weight: bold; letter-spacing: 6px; color: #1c1236;'>
                        {$this->otp}
                    </div>
                    <p style='font-size: 13px; color: #6b7280;'>Kode berlaku selama {$this->expiresInMinutes} menit.</p>
                </div>
            ",
        );
    }
}
