<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments)
    {
        if (! $payments->handleNotification($request->all())) {
            return response()->json(['message' => 'Signature tidak valid.'], 403);
        }

        return response()->json(['message' => 'OK']);
    }
}
