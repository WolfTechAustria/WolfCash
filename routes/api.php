<?php

use App\Http\Controllers\Api\CloudPrntController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\DiscoveryController;
use App\Http\Controllers\Api\EpsonSdpController;
use App\Http\Controllers\Api\MobileSessionController;
use App\Http\Controllers\Api\SumUpWebhookController;
use App\Http\Controllers\Api\TapToPayController;
use Illuminate\Support\Facades\Route;


/*
|--------------------------------------------------------------------------
| Server Discovery
|--------------------------------------------------------------------------
*/

Route::post(
    '/discovery/identify',
    [DiscoveryController::class, 'identify']
)->middleware('throttle:30,1');


/*
|--------------------------------------------------------------------------
| SumUp Webhook
|--------------------------------------------------------------------------
|
| Ergebnisse von Terminal- und Online-Zahlungen. Nur ein Anstoß, der
| Stand wird immer bei SumUp selbst abgefragt.
|
*/

Route::post(
    '/sumup/webhook',
    SumUpWebhookController::class
)->middleware('throttle:120,1')->name('sumup.webhook');


/*
|--------------------------------------------------------------------------
| Device Registration
|--------------------------------------------------------------------------
*/

Route::prefix('device')->group(function (): void {

    Route::post(
        '/register',
        [DeviceController::class, 'register']
    );

    Route::post(
        '/status',
        [DeviceController::class, 'status']
    );

});


/*
|--------------------------------------------------------------------------
| Authenticated Mobile Device API
|--------------------------------------------------------------------------
*/

Route::middleware('device.auth')
    ->group(function (): void {

        Route::post(
            '/mobile/session',
            [MobileSessionController::class, 'store']
        );

        // Kurzlebiges SumUp-Token für das Tap-to-Pay-SDK der App
        Route::post(
            '/sumup/tap-to-pay/credentials',
            [TapToPayController::class, 'credentials']
        )->middleware('throttle:30,1');

        // Admin bestätigt die Aktivierung (Apples Nutzungsbedingungen)
        Route::post(
            '/sumup/tap-to-pay/activation-grant',
            [TapToPayController::class, 'activationGrant']
        )->middleware('throttle:5,1');
    });


/*
|--------------------------------------------------------------------------
| Star CloudPRNT
|--------------------------------------------------------------------------
|
| Drucker vor Ort holen ihre Bons selbst ab (Server z. B. in der Cloud).
| Die geheime Adresse steht beim Drucker im Admin unter "Drucker".
|
*/

Route::match(
    ['get', 'post', 'delete'],
    '/cloudprnt/{token}',
    CloudPrntController::class
)->middleware('throttle:240,1')->name('cloudprnt');


/*
|--------------------------------------------------------------------------
| Epson Server Direct Print
|--------------------------------------------------------------------------
|
| Gleiches Prinzip für Epson-Drucker mit ePOS: Der Drucker fragt per POST
| nach Bons und meldet danach das Ergebnis.
|
*/

Route::post(
    '/epson-sdp/{token}',
    EpsonSdpController::class
)->middleware('throttle:240,1')->name('epson-sdp');
