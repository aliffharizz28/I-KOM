<?php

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
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
        ]);
        // Hanya terima nama hos dalam APP_URL, supaya pautan (contohnya reset kata laluan)
        // tidak boleh dibina dengan hos palsu
        $middleware->trustHosts(
            at: function () {
                $hos = parse_url((string) config('app.url'), PHP_URL_HOST);
                return $hos ? ['^' . preg_quote($hos) . '$'] : [];
            },
            subdomains: false,
        );
        $middleware->web(append: [
            \App\Http\Middleware\PengepalaKeselamatan::class,
            \Illuminate\Session\Middleware\AuthenticateSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
