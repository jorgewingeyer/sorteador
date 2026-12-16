<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\CerrarSesionDeCuentaDesactivada;
use App\Http\Middleware\ExigirCambioDeContrasena;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Las direcciones de los proxies de confianza salen de TRUSTED_PROXIES (config/trustedproxy.php).
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR |
            Request::HEADER_X_FORWARDED_HOST |
            Request::HEADER_X_FORWARDED_PORT |
            Request::HEADER_X_FORWARDED_PROTO
        );

        $middleware->authenticateSessions();

        // Quien ya inició sesión y abre el ingreso va al panel.
        $middleware->redirectUsersTo(fn (): string => config('fortify.home'));

        $middleware->alias([
            'contrasena.vigente' => ExigirCambioDeContrasena::class,
        ]);

        // Al principio del grupo, para que también lleven los encabezados las redirecciones de `auth`.
        $middleware->web(prepend: [
            AddSecurityHeaders::class,
        ], append: [
            CerrarSesionDeCuentaDesactivada::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
