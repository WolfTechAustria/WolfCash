<?php

namespace App\Http\Controllers;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\Device;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Startseite des Kiosk-Browsers auf einem All-in-One-Kassengerät.
 *
 * deploy/install.sh --kiosk legt mit wolfcash:kiosk-device ein
 * freigegebenes Gerät an und öffnet Chromium mit dessen Fingerprint.
 * Hier wird er als Geräte-Cookie gesetzt, damit die Kasse ohne
 * Freigabe-Seite startet. Der Fingerprint ist das Geheimnis, genau wie
 * der Cookie eines freigegebenen Browsers; ein unbekannter Wert setzt
 * nichts.
 */
class KioskStartController extends Controller
{
    public const COOKIE = 'wolfcash_kiosk';

    public function __invoke(Request $request): RedirectResponse
    {
        $fingerprint = (string) $request->query('device', '');
        $redirect = redirect('/');

        if ($fingerprint === '' || strlen($fingerprint) > 255) {
            return $redirect;
        }

        $device = Device::query()
            ->where('fingerprint', $fingerprint)
            ->where('platform', 'kiosk')
            ->first();

        if (! $device || $device->status !== DeviceStatus::Approved) {
            return $redirect;
        }

        $minutes = 60 * 24 * 365 * 5;

        return $redirect
            ->withCookie(cookie(EnsureFloorDevice::COOKIE, $fingerprint, $minutes, '/', null, false, false, false, 'Lax'))
            ->withCookie(cookie(self::COOKIE, '1', $minutes, '/', null, false, false, false, 'Lax'));
    }
}
