<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    protected function success(string $message, array $data = [], int $code = 200): JsonResponse
    {
        $payload = ['status' => 'success', 'message' => $message];
        if ($data !== []) $payload['data'] = $data;
        return response()->json($payload, $code);
    }

    protected function failed(string $message, int $code = 422, array $data = []): JsonResponse
    {
        $payload = ['status' => 'failed', 'message' => $message];
        if ($data !== []) $payload['data'] = $data;
        return response()->json($payload, $code);
    }
}
