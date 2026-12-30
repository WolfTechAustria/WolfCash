<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ausloggen aus dem Admin. Das Protokoll schreibt der Logout-Listener
 * im AppServiceProvider. Auch ohne gültige Anmeldung aufrufbar, dann
 * geht es einfach zur Anmeldeseite.
 */
class LogoutController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        // Die Freigabe des Geräts in der App ist keine Benutzeranmeldung und bleibt
        $mobileDeviceId = $request->session()->get('mobile_device_id');

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($mobileDeviceId) {
            $request->session()->put('mobile_device_id', $mobileDeviceId);
        }

        return redirect()->route('login');
    }
}
