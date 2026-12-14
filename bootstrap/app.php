<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // semua error di /api/* dikembalikan sebagai JSON (401, 403, 404, 422, dst.)
        $exceptions->shouldRenderJsonWhen(
            fn ($request, $e) => $request->is('api/*') || $request->expectsJson()
        );

        // Termasuk kegagalan validasi dan route model binding sebelum controller dijalankan.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if (! $request->is('api/*') || $request->is('api/admin', 'api/admin/*')
                || ! $response instanceof JsonResponse || $response->getStatusCode() < 400) {
                return $response;
            }

            $payload = $response->getData(true);
            if (empty($payload['message'])) {
                $payload['message'] = Response::$statusTexts[$response->getStatusCode()] ?? 'Permintaan gagal.';
            }

            return $response->setData(['status' => 'failed'] + $payload);
        });
    })->create();
