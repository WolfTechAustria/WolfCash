<?php

use Illuminate\Support\Facades\Route;
use App\Livewire\Admin\Dashboard\Index as DashboardIndex;
use App\Livewire\Admin\Devices\Index as DevicesIndex;
use App\Livewire\Admin\CardReaders\Index as CardReadersIndex;
use App\Livewire\Admin\Clubs\Index as ClubsIndex;
use App\Livewire\Pos\Index as PosIndex;
use App\Livewire\Pos\StationaryIndex;
use App\Livewire\Admin\Tables\Index as TablesIndex;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Livewire\Admin\ProductGroups\Index as ProductGroupsIndex;
use App\Livewire\Admin\ProductCategories\Index as ProductCategoriesIndex;
use App\Livewire\Admin\Printers\Index as PrintersIndex;
use App\Livewire\Admin\ProductionStations\Index as ProductionStationsIndex;
use App\Livewire\Admin\PrintJobs\Index as PrintJobsIndex;
use App\Livewire\Production\Articles as ProductionArticles;
use App\Livewire\Production\Index as ProductionIndex;
use App\Livewire\Pos\Checkout;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Livewire\Admin\Orders\Show as OrderShow;
use App\Livewire\Admin\Cancellations\Index as CancellationsIndex;
use App\Livewire\Admin\DailySummary\Index as DailySummaryIndex;
use App\Livewire\Admin\DailyClosings\Index as DailyClosingsIndex;
use App\Livewire\Admin\DailyClosings\Show as DailyClosingShow;
use App\Livewire\Admin\ProductReports\Index as ProductReportsIndex;
use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Livewire\Admin\SystemReset\Index as SystemResetIndex;
use App\Livewire\Admin\Updates\Index as UpdatesIndex;
use App\Livewire\Admin\FailedJobs\Index as FailedJobsIndex;
use App\Livewire\Admin\Backups\Index as BackupsIndex;
use App\Livewire\Admin\Users\Index as UsersIndex;
use App\Livewire\Admin\ActivityLog\Index as ActivityLogIndex;
use App\Http\Controllers\MobileWebSessionController;
use App\Livewire\SelfOrder\Index as SelfOrderIndex;
use Illuminate\Http\Request;
use App\Livewire\SelfOrder\PaymentStatus;
use App\Http\Controllers\SelfOrderContinueController;
use App\Http\Controllers\Admin\TableQrController;
use App\Http\Controllers\Admin\SumUpOAuthController;


/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::view('/', 'welcome');

// Vereinslogo der Startseite (Admin → Einstellungen → Logo)
Route::get('/logo', \App\Http\Controllers\StartLogoController::class)->name('start-logo');

// Lade-Overlay auf allen Geräten während einer Update-Installation
// (resources/js/update-overlay.js); im Wartungsmodus 503.
Route::get('/system/update-status', fn (\App\Services\UpdateManager $updates) => response()
    ->json(['busy' => $updates->isBusyForClients()])
    ->header('Cache-Control', 'no-store'))
    ->name('system.update-status');

// Kiosk-Browser auf dem Kassengerät selbst (deploy/install.sh --kiosk)
Route::get('/kiosk/start', \App\Http\Controllers\KioskStartController::class)
    ->middleware('throttle:20,1')
    ->name('kiosk.start');

// Demo-Server: Einrichtungs-QR-Code öffentlich (z. B. für Store-Prüfer), sonst 404
Route::get('/demo', function (\App\Services\MobileSetupLink $setupLink) {
    abort_unless(config('demo.enabled') && $setupLink->isAvailable(), 404);

    return view('demo', [
        'qr' => \F9WebLtd\QrCode\Facades\QrCode::format('svg')->size(260)->margin(1)->generate($setupLink->url()),
    ]);
})->name('demo');

Route::get('/o/{token}',SelfOrderIndex::class)->name('self-order.index');

Route::get('/self-order/{selfOrder}/payment/success',PaymentStatus::class)->name('self-order.payment.success');

Route::get('/self-order/continue',SelfOrderContinueController::class)->name('self-order.continue');

// Rücksprung von der SumUp-Anmeldung (Tap to Pay), abgesichert über den state
Route::get('/sumup/oauth/callback', [SumUpOAuthController::class, 'callback'])
    ->middleware('throttle:20,1')
    ->name('sumup.oauth.callback');

Route::get('/self-order/resume/{tableSession}',\App\Livewire\SelfOrder\Index::class)
    ->middleware('signed')
    ->name('self-order.resume');



/*
|--------------------------------------------------------------------------
| Auth Routes (dein eigenes Livewire Login)
|--------------------------------------------------------------------------
*/

Route::view('/login', 'auth.login')->name('login');
Route::post('/logout', \App\Http\Controllers\LogoutController::class)->name('logout');

// Passwort vergessen: Link per E-Mail (Mailserver aus Admin → Einstellungen)
Route::view('/passwort-vergessen', 'auth.forgot-password')->name('password.request');
Route::get('/passwort-zuruecksetzen/{token}', fn (string $token) => view('auth.reset-password', ['token' => $token]))
    ->name('password.reset');

// Einladung neuer Benutzer: gleiche Seite, Link gilt länger
Route::get('/einladung/{token}', fn (string $token) => view('auth.reset-password', ['token' => $token, 'invitation' => true]))
    ->name('password.invitation');


/*
|--------------------------------------------------------------------------
| Kassen-/Kellner-/Produktionsoberflächen
|--------------------------------------------------------------------------
|
| Nur für freigegebene Geräte (Browser-Cookie oder Mobile-App-Session)
| sowie angemeldete Admins, siehe EnsureFloorDevice.
|
*/

Route::middleware('device.floor')->group(function () {

    Route::get('/pos', PosIndex::class)
        ->name('pos.index');

    Route::get('/pos/stationary/{table}', StationaryIndex::class)
        ->name('pos.stationary');

    Route::get('/pos/checkout/{table}', Checkout::class)
        ->name('pos.checkout');

    Route::get('/production', ProductionIndex::class)
        ->name('production.index');

    Route::get('/production/articles', ProductionArticles::class)
        ->name('production.articles');

    // Abholnummern: Ausgabe (Personal) und Abholanzeige (Gäste)
    Route::get('/production/pickup', \App\Livewire\Production\Pickup::class)
        ->name('production.pickup');

    Route::get('/pickup', \App\Livewire\Pickup\Display::class)
        ->name('pickup.display');

    // Stationsauswahl in deploy/install-kuechenmonitor.sh
    Route::get('/production/stations', fn () => response()->json(
        \App\Models\ProductionStation::query()->orderBy('name')->get(['id', 'name'])
    ))->name('production.stations');

});


/*
 * App Route
 */
Route::get(
    '/mobile/session/{code}',
    [MobileWebSessionController::class, 'consume']
)->name('mobile.session.consume');

Route::get(
    '/mobile/ready',
    function (Request $request) {
        abort_unless(
            $request->session()
                ->has('mobile_device_id'),
            403
        );

        return response()->view(
            'mobile.ready',
            [
                'deviceId' =>
                    $request->session()
                        ->get(
                            'mobile_device_id'
                        ),
            ]
        );
    }
);

/*
|--------------------------------------------------------------------------
| Protected Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    Route::get('/dashboard', DashboardIndex::class)->name('dashboard');

    Route::prefix('admin')->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Betrieb (Admins und Mitarbeiter)
        |--------------------------------------------------------------------------
        */

        Route::get('/', DashboardIndex::class)->name('admin.dashboard');

        // Bestellübersicht
        Route::get('/orders', OrdersIndex::class)
            ->name('admin.orders');

        Route::get('/orders/{order}', OrderShow::class)
            ->name('admin.orders.show');

        // Stornierungen
        Route::get('/cancellations', CancellationsIndex::class)
            ->name('admin.cancellations');

        // Tagesabrechnung
        Route::get('/daily-summary', DailySummaryIndex::class)
            ->name('admin.daily-summary');

        Route::get(
            '/daily-closings',
            DailyClosingsIndex::class
        )->name('admin.daily-closings');

        Route::get(
            '/daily-closings/{dailyClosing}',
            DailyClosingShow::class
        )->name('admin.daily-closings.show');

        // Kassensturz je Kellner/Kassa
        Route::get('/cash-counts', \App\Livewire\Admin\CashCounts\Index::class)
            ->middleware('feature:cash_counts')
            ->name('admin.cash-counts');

        // Veranstaltungen: Gesamtauswertung über mehrere Tagesabschlüsse
        Route::get('/events', \App\Livewire\Admin\Events\Index::class)
            ->middleware('feature:events')
            ->name('admin.events');

        Route::get('/events/{event}', \App\Livewire\Admin\Events\Show::class)
            ->middleware('feature:events')
            ->name('admin.events.show');

        // Endauswertung je Kellner mit Excel-Export
        Route::get('/waiter-reports', \App\Livewire\Admin\WaiterReports\Index::class)
            ->name('admin.waiter-reports');

        // Verkaufsstatistik
        Route::get(
            '/product-reports',
            ProductReportsIndex::class
        )->name('admin.product-reports');

        // Druckjobs
        Route::get('/print-jobs', PrintJobsIndex::class)
            ->name('admin.print-jobs');

        // Trainingsmodus je Gerät (Kellnerschulung)
        Route::get('/training', \App\Livewire\Admin\Training\Index::class)
            ->name('admin.training');

        // Nachrichten an Kellner und Arbeitsplätze
        Route::get('/messages', \App\Livewire\Admin\StaffMessages\Index::class)
            ->name('admin.messages');

        // Anleitung und Dokumentation (aus docs/admin/ADMIN-ANLEITUNG.md)
        Route::get('/anleitung', \App\Livewire\Admin\Manual\Index::class)
            ->name('admin.manual');

        Route::get('/anleitung/bilder/{image}', \App\Http\Controllers\Admin\ManualImageController::class)
            ->where('image', '[A-Za-z0-9_-]+\.png')
            ->name('admin.manual.image');

        /*
        |--------------------------------------------------------------------------
        | Konfiguration (nur Admins)
        |--------------------------------------------------------------------------
        */

        /*
        |--------------------------------------------------------------------------
        | Vereinsverwaltung (Admins und Vereins-Admins für ihren Verein)
        |--------------------------------------------------------------------------
        */

        Route::middleware('club-admin')->group(function () {

            // Vereine (Stammdaten, Belegkopf)
            Route::get('/clubs', ClubsIndex::class)
                ->name('admin.clubs');

            // RKSV: Registrierkasse je Verein (A-Trust), DEP-Export, Belege
            Route::get('/accounting-export', \App\Livewire\Admin\AccountingExport\Index::class)
                ->middleware('feature:accounting')
                ->name('admin.accounting-export');

            Route::get('/rksv', \App\Livewire\Admin\Rksv\Index::class)
                ->middleware('feature:rksv')
                ->name('admin.rksv');
            Route::get('/rksv/{cashRegister}/dep', [\App\Http\Controllers\Admin\RksvController::class, 'dep'])
                ->name('admin.rksv.dep');
            Route::get('/rksv/belege/{receipt}', [\App\Http\Controllers\Admin\RksvController::class, 'receipt'])
                ->name('admin.rksv.receipt');

            // SumUp-Kartenterminals, Zugangsdaten, Tap to Pay
            Route::get('/card-readers', CardReadersIndex::class)
                ->middleware('feature:card_payment')
                ->name('admin.card-readers');

            Route::get('/sumup/connect', [SumUpOAuthController::class, 'redirect'])
                ->name('admin.sumup.connect');

            // Helfer mit Verpflegungs-Kontingent und Helferkarten
            Route::get('/helpers', \App\Livewire\Admin\Helpers\Index::class)
                ->middleware('feature:helpers')
                ->name('admin.helpers');

            // Preisaktionen (z. B. Happy Hour)
            Route::get('/price-promotions', \App\Livewire\Admin\PricePromotions\Index::class)
                ->middleware('feature:price_promotions')
                ->name('admin.price-promotions');

            // Daten zurücksetzen (Vereins-Admins: nur die ihres Vereins)
            Route::get('/system-reset', SystemResetIndex::class)
                ->name('admin.system-reset');

            // Geräte (Vereins-Admins: nur eigene und wartende)
            Route::get('/devices', DevicesIndex::class)
                ->name('admin.devices');

            // Speisekarte (Vereins-Admins: nur eigene Kategorien/Produkte)
            Route::get('/products', ProductsIndex::class)
                ->name('admin.products');
            Route::get('/product-groups', ProductGroupsIndex::class)
                ->name('admin.product-groups');
            Route::get('/product-categories', ProductCategoriesIndex::class)
                ->name('admin.product-categories');
        });

        Route::middleware('admin')->group(function () {

            // Tables Management
            Route::get('/tables', TablesIndex::class)
                ->name('admin.tables');

            // Druckermanagement
            Route::get('/printers', PrintersIndex::class)
                ->name('admin.printers');

            // Arbeitsplätze
            Route::get('/production-stations', ProductionStationsIndex::class)
                ->name('admin.production-stations');

            // Einstellungen
            Route::get('/settings', SettingsIndex::class)
                ->name('admin.settings');

            // Benutzerverwaltung
            Route::get('/users', UsersIndex::class)
                ->name('admin.users');

            // Protokoll (Audit-Log)
            Route::get('/activity-log', ActivityLogIndex::class)
                ->name('admin.activity-log');

            // Fehlgeschlagene Hintergrund-Jobs (Badge in der Übersicht)
            Route::get('/failed-jobs', FailedJobsIndex::class)
                ->name('admin.failed-jobs');

            // Datensicherung (nächtlich, manuell, Download)
            Route::get('/backups', BackupsIndex::class)
                ->name('admin.backups');

            // Software-Updates
            Route::get('/updates', UpdatesIndex::class)
                ->name('admin.updates');

            // Zustand für das Lade-Overlay während einer Installation;
            // im Wartungsmodus antwortet Laravel hier mit 503.
            Route::get('/updates/status', function (\App\Services\UpdateManager $updates) {
                $status = $updates->status();

                return response()->json([
                    'busy' => $updates->isBusy(),
                    'state' => $status['state'],
                    'result' => $status['result'],
                ])->header('Cache-Control', 'no-store');
            })->name('admin.updates.status');

            // PDF QR Code ansicht
            Route::get('/tables/{table}/qr/pdf', [TableQrController::class, 'pdf'])
                ->name('admin.tables.qr.pdf');

            Route::get('/tables/{table}/qr/png', [TableQrController::class, 'png'])
                ->name('admin.tables.qr.png');

            Route::get('/tables/qr/pdf', [TableQrController::class, 'pdfAll'])
                ->name('admin.tables.qr.pdf-all');
        });
    });
});
