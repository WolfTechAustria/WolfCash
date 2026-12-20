<?php

namespace App\Http\Controllers;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\Device;
use App\Models\ProductionStation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Startseite der Vollbild-Browser auf eigenen WolfCash-Geräten.
 *
 * - All-in-One-Kasse (platform "kiosk"): deploy/install.sh --kiosk legt
 *   mit wolfcash:kiosk-device ein freigegebenes Gerät an und öffnet
 *   Chromium mit dessen Fingerprint. Weiter zur Startseite, dazu der
 *   Kiosk-Cookie für Bildschirmtastatur und Start-Knopf.
 * - Küchenmonitor (platform "kds"): deploy/install-kuechenmonitor.sh
 *   registriert das Gerät über die Geräte-API, ein Admin gibt es frei.
 *   Weiter direkt zum Küchenmonitor der eingestellten Station, mit
 *   view=pickup zur Abholanzeige für die Gäste.
 *
 * Hier wird der Fingerprint als Geräte-Cookie gesetzt, damit die
 * Oberfläche ohne Freigabe-Seite startet. Der Fingerprint ist das
 * Geheimnis, genau wie der Cookie eines freigegebenen Browsers; ein
 * unbekannter Wert setzt nichts.
 */
class KioskStartController extends Controller
{
    public const COOKIE = 'wolfcash_kiosk';

    public const PLATFORM_KIOSK = 'kiosk';

    public const PLATFORM_KDS = 'kds';

    public function __invoke(Request $request): RedirectResponse
    {
        $fingerprint = (string) $request->query('device', '');

        if ($fingerprint === '' || strlen($fingerprint) > 255) {
            return redirect('/');
        }

        $device = Device::query()
            ->where('fingerprint', $fingerprint)
            ->whereIn('platform', [self::PLATFORM_KIOSK, self::PLATFORM_KDS])
            ->first();

        if (! $device || $device->status !== DeviceStatus::Approved) {
            return redirect('/');
        }

        $minutes = 60 * 24 * 365 * 5;
        $deviceCookie = cookie(EnsureFloorDevice::COOKIE, $fingerprint, $minutes, '/', null, false, false, false, 'Lax');

        if ($device->platform === self::PLATFORM_KDS) {
            // Abholanzeige statt Küchenmonitor (install-kuechenmonitor.sh: Ansicht)
            $route = $request->query('view') === 'pickup' ? 'pickup.display' : 'production.index';

            return redirect()
                ->route($route, array_filter(['station' => $this->station($request)]))
                ->withCookie($deviceCookie);
        }

        return redirect('/')
            ->withCookie($deviceCookie)
            ->withCookie(cookie(self::COOKIE, '1', $minutes, '/', null, false, false, false, 'Lax'));
    }

    /**
     * Station des Küchenmonitors; unbekannt oder leer = alle Stationen.
     */
    private function station(Request $request): ?int
    {
        $station = filter_var($request->query('station'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $station !== false && ProductionStation::query()->whereKey($station)->exists()
            ? $station
            : null;
    }
}
