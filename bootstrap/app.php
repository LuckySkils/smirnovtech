<?php

use App\Http\Middleware\BasicAuth;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // За HTTPS-прокси (nginx и т. п.) доверяем X-Forwarded-*: иначе ссылки на ассеты и редиректы
        // строятся как http:// → Mixed Content. TRUSTED_PROXIES: «*» (по умолчанию) или список адресов через запятую.
        $proxies = trim((string) env('TRUSTED_PROXIES', '*'));
        $middleware->trustProxies(at: $proxies === '*' || $proxies === '' ? '*' : array_map('trim', explode(',', $proxies)));

        $middleware->web(prepend: [
            BasicAuth::class,
        ], append: [
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
