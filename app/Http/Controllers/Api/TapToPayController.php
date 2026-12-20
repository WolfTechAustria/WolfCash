<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Device;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SumUp\SumUpException;
use App\Services\SumUp\SumUpOAuth;
use App\Services\SumUp\SumUpSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Zugangsdaten für das SumUp-Tap-to-Pay-SDK in der App.
 *
 * Nur freigegebene Geräte (device.auth) bekommen ein kurzlebiges
 * Zugriffstoken; ein gesperrtes Gerät verliert den Zugang damit
 * spätestens nach Ablauf des Tokens.
 */
class TapToPayController extends Controller
{
    public function credentials(Request $request, SumUpOAuth $oauth): JsonResponse
    {
        if (! Setting::cardPaymentEnabled()) {
            return $this->unavailable('Kartenzahlung ist deaktiviert.');
        }

        /*
         * Das Gerät kassiert für seinen Verein: Token und Händlercode
         * kommen vom SumUp-Konto dieses Vereins.
         */
        $device = $request->attributes->get('device');
        $clubId = Club::collectorId($device instanceof Device ? $device->club_id : null);

        $oauth = $oauth->forClub($clubId);

        $affiliateKey = (string) app(SumUpSettings::class)->forClub($clubId)->get('affiliate_key');

        if ($affiliateKey === '' || ! $oauth->isConfigured() || ! $oauth->isConnected()) {
            return $this->unavailable('Tap to Pay ist am Server nicht eingerichtet.');
        }

        try {
            $token = $oauth->accessToken();
        } catch (SumUpException $exception) {
            report($exception);

            return $this->unavailable($exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return $this->unavailable('SumUp ist gerade nicht erreichbar.');
        }

        return response()->json([
            'access_token' => $token['access_token'],
            'expires_at' => $token['expires_at']->toIso8601String(),
            'merchant_code' => $token['merchant_code'],
            'affiliate_key' => $affiliateKey,
        ]);
    }

    /**
     * Apple verlangt, dass nur ein Admin die Nutzungsbedingungen für
     * Tap to Pay akzeptiert. Die App fragt deshalb vor der Aktivierung
     * nach den Zugangsdaten eines Admins; hier werden sie nur geprüft,
     * eine Sitzung entsteht nicht.
     */
    public function activationGrant(Request $request, ActivityLogger $logger): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        /** @var Device|null $device */
        $device = $request->attributes->get('device');

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $logger->log(
                ActivityLog::TAP_TO_PAY_ACTIVATION,
                'Tap to Pay: Admin-Freigabe abgelehnt (falsche Zugangsdaten)'.$this->deviceSuffix($device),
                $device,
                ['granted' => false],
            );

            return response()->json(['message' => 'E-Mail oder Passwort ist falsch.'], 422);
        }

        // Auch Vereins-Admins: sie verantworten das SumUp-Konto ihres Vereins.
        if (! $user->isAnyAdmin()) {
            $logger->log(
                ActivityLog::TAP_TO_PAY_ACTIVATION,
                "Tap to Pay: Admin-Freigabe abgelehnt, {$user->name} ist kein Admin".$this->deviceSuffix($device),
                $device,
                ['granted' => false],
                $user->id,
            );

            return response()->json(['message' => 'Tap to Pay kann nur ein Admin aktivieren.'], 403);
        }

        $logger->log(
            ActivityLog::TAP_TO_PAY_ACTIVATION,
            "Tap to Pay: Aktivierung durch {$user->name} freigegeben".$this->deviceSuffix($device),
            $device,
            ['granted' => true],
            $user->id,
        );

        return response()->json(['granted' => true, 'name' => $user->name]);
    }

    private function deviceSuffix(?Device $device): string
    {
        return $device ? " (Gerät „{$device->name}“)" : '';
    }

    private function unavailable(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 503);
    }
}
