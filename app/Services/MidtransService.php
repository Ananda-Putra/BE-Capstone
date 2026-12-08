<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;

class MidtransService
{
    private string $serverKey;

    public function __construct()
    {
        $this->serverKey      = trim((string) config('midtrans.server_key'));
        Config::$serverKey    = $this->serverKey;
        Config::$isProduction = (bool) config('midtrans.is_production');
        Config::$isSanitized  = true;
        Config::$is3ds        = true;
    }

    public function snapToken(array $params): string
    {
        return Snap::getSnapToken($params);
    }

    public function validSignature(array $p): bool
    {
        $expected = hash(
            'sha512',
            ($p['order_id'] ?? '') . ($p['status_code'] ?? '') . ($p['gross_amount'] ?? '') . $this->serverKey
        );

        $valid = hash_equals($expected, (string) ($p['signature_key'] ?? ''));

        if (! $valid) {
            Log::warning('Midtrans signature mismatch', [
                'order_id'         => $p['order_id'] ?? null,
                'status_code'      => $p['status_code'] ?? null,
                'gross_amount'     => $p['gross_amount'] ?? null,
                'server_key_empty' => $this->serverKey === '',
                'server_key_start' => substr($this->serverKey, 0, 15),
            ]);
        }

        return $valid;
    }
}
