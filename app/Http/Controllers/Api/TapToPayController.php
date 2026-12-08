<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\SumUp\SumUpException;
use App\Services\SumUp\SumUpOAuth;
use App\Services\SumUp\SumUpSettings;
use Illuminate\Http\JsonResponse;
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
    public function credentials(SumUpOAuth $oauth): JsonResponse
    {
        if (! Setting::cardPaymentEnabled()) {
            return $this->unavailable('Kartenzahlung ist deaktiviert.');
        }

        $affiliateKey = (string) app(SumUpSettings::class)->get('affiliate_key');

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

    private function unavailable(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 503);
    }
}
