<?php

namespace App\Providers;

use App\Http\Middleware\EnsureFloorDevice;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Models\ActivityLog;
use App\Models\User;
use App\Printing\EscPosNetworkTransport;
use App\Printing\CloudPrintQueueTransport;
use App\Printing\PrinterRoutingTransport;
use App\Printing\PrintTransport;
use App\Printing\SimulationPrintTransport;
use App\Services\ActivityLogger;
use App\Services\ServerMetrics;
use App\Services\SumUp\SumUpSettings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Einmal pro Request bzw. Queue-Job aus der Datenbank geladen
        $this->app->scoped(SumUpSettings::class);
        $this->app->scoped(\App\Services\PriceResolver::class);

        $this->app->bind(
            PrintTransport::class,
            function ($app) {
                $direct = match (config('printing.driver')) {
                    'simulation' =>
                    new SimulationPrintTransport(),

                    'escpos_network' =>
                    new EscPosNetworkTransport(),

                    default =>
                    throw new RuntimeException(
                        'Unbekannter PRINT_DRIVER: '
                        .config('printing.driver')
                    ),
                };

                return new PrinterRoutingTransport(
                    $direct,
                    new CloudPrintQueueTransport(),
                );
            }
        );
    }

    public function boot(): void
    {
        /*
         * Jedes Update (wolfcash-deploy) ruft „artisan optimize“ auf und
         * stellt dabei die Schreibrechte für www-data wieder her.
         */
        $this->optimizes(optimize: 'wolfcash:fix-permissions');

        /*
         * Geräteprüfung nicht nur beim Seitenaufruf, sondern auch
         * bei jedem Livewire-Request der Kassenoberflächen.
         */
        Livewire::addPersistentMiddleware([
            EnsureFloorDevice::class,
            EnsureUserIsAdmin::class,
        ]);

        // Für @can('admin') in den Views
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());

        Event::listen(function (Login $event): void {
            app(ActivityLogger::class)->log(
                ActivityLog::LOGIN,
                "Anmeldung {$event->user->name}",
                userId: $event->user->getAuthIdentifier(),
            );
        });

        Event::listen(function (Failed $event): void {
            $email = (string) ($event->credentials['email'] ?? '');

            app(ActivityLogger::class)->log(
                ActivityLog::LOGIN_FAILED,
                "Fehlgeschlagene Anmeldung für {$email}",
                properties: ['email' => $email],
            );
        });

        Event::listen(function (Logout $event): void {
            if (! $event->user) {
                return;
            }

            app(ActivityLogger::class)->log(
                ActivityLog::LOGOUT,
                "Abmeldung {$event->user->name}",
                userId: $event->user->getAuthIdentifier(),
            );
        });

        /*
         * Lebenszeichen der Queue-Worker für das Badge "Queue-Worker".
         * Looping feuert bei jedem Durchlauf, auch im Leerlauf; höchstens
         * alle 30 s in den Cache schreiben.
         */
        Queue::looping(function (): void {
            static $last = 0;

            if (time() - $last >= 30) {
                $last = time();
                Cache::forever(ServerMetrics::WORKER_HEARTBEAT, $last);
            }
        });
    }
}
