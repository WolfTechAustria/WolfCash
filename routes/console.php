<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;


use App\Models\MobileSessionCode;
use App\Services\CardPaymentService;
use App\Services\SelfOrderPaymentService;
use App\Services\StockService;
use App\Services\ServerMetrics;
use Illuminate\Support\Facades\Cache;

Schedule::call(function (): void {
    MobileSessionCode::query()
        ->where('created_at', '<', now()->subDay())
        ->delete();
})->daily();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Auffangnetz: druckt Aufträge, die länger als 2 Minuten offen hängen
 * (Druck-Worker gestoppt o. Ä.). Den Normalfall erledigt die Queue.
 */
Schedule::command('print:process')
    ->everyThirtySeconds()
    ->withoutOverlapping();

/*
 * Verfallene Warenkorb-Reservierungen freigeben
 * (15 Min. Inaktivität, abgebrochene Self-Order-Zahlungen).
 */
Schedule::call(fn () => app(StockService::class)->purgeExpired())
    ->name('stock:purge-expired-reservations')
    ->everyMinute()
    ->withoutOverlapping();

/*
 * SumUp-Zahlungen abgleichen, die niemand mehr verfolgt (Kasse
 * geschlossen, Gast hat die Seite verlassen, Webhook verloren):
 * abschließen bzw. nach Ablauf abbrechen.
 */
Schedule::call(function (): void {
    app(CardPaymentService::class)->syncPending();
    app(SelfOrderPaymentService::class)->syncPending();
})
    ->name('sumup:sync-pending')
    ->everyMinute()
    ->withoutOverlapping();

/*
 * Lebenszeichen des Zeitplaners für das Badge "Zeitplaner" in der
 * Übersicht: Bleibt es aus, laufen Druck-Fallback, SumUp-Abgleich und
 * Datensicherung nicht (Cron/systemd-Timer für schedule:run fehlt).
 */
Schedule::call(fn () => Cache::forever(ServerMetrics::SCHEDULER_HEARTBEAT, now()->timestamp))
    ->name('heartbeat:scheduler')
    ->everyMinute();

/*
 * Nächtliche Datensicherung (nach dem Update-Check um 03:00).
 */
Schedule::command('wolfcash:backup')
    ->dailyAt('04:00')
    ->withoutOverlapping();

/*
 * RKSV: nach einem Ausfall der Signatur den Sammelbeleg signieren,
 * sobald A-Trust wieder erreichbar ist, und Monatsbelege anlegen.
 */
Schedule::call(fn () => app(\App\Services\Rksv\RksvService::class)->maintain())
    ->name('rksv:maintain')
    ->everyMinute()
    ->withoutOverlapping();
