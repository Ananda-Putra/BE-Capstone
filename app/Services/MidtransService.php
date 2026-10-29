<?php
namespace App\Services;

use Midtrans\Config;
use Midtrans\Snap;

class MidtransService
{
    public function __construct()
    {
        Config::$serverKey    = config('midtrans.server_key');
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
            ($p['order_id'] ?? '') . ($p['status_code'] ?? '') . ($p['gross_amount'] ?? '') . config('midtrans.server_key')
        );

        return hash_equals($expected, (string) ($p['signature_key'] ?? ''));
    }
}