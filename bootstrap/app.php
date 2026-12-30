<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\AuthenticateDevice;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'device.approved' => \App\Http\Middleware\EnsureDeviceIsApproved::class,
            'device.auth' => AuthenticateDevice::class,
            'device.floor' => \App\Http\Middleware\EnsureFloorDevice::class,
            'admin' => \App\Http\Middleware\EnsureUserIsAdmin::class,
            'club-admin' => \App\Http\Middleware\EnsureUserIsClubAdmin::class,
            'feature' => \App\Http\Middleware\EnsureFeatureEnabled::class,
        ]);
        $middleware->trustProxies(at: '*');

        /*
         * Vor StartSession: Session-Cookie im lokalen Netz ohne Secure.
         */
        $middleware->web(prepend: [
            \App\Http\Middleware\AllowLocalNetworkHttp::class,
        ]);

        /*
         * Wird direkt per JavaScript (document.cookie) gesetzt und
         * gelesen, u. a. für die Day/Night-Umschaltung der Kellner-UI.
         * Ohne Ausnahme würde die serverseitige Entschlüsselung des
         * unverschlüsselten Client-Cookies fehlschlagen.
         */
        $middleware->encryptCookies(except: [
            'wolfcash_theme',

            /*
             * Geräte-Fingerprint, von der Freigabe-Seite aus
             * localStorage gesetzt (EnsureFloorDevice).
             */
            'wolfcash_device',

            /*
             * Kiosk-Modus (Bildschirmtastatur, Start-Knopf), gesetzt
             * von /kiosk/start, gelesen von resources/js/kiosk.js.
             */
            'wolfcash_kiosk',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // Ausloggen nach abgelaufener Sitzung: zur Anmeldung statt „Page Expired“
        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => $e->getStatusCode() === 419 && $request->is('logout')
            ? redirect()->route('login')
            : null);
    })->create();
