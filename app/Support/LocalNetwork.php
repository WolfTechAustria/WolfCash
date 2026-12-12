<?php

namespace App\Support;

/**
 * Zugriff über das lokale Netz (Mobile-App mit Autodiscovery,
 * http://<private IPv4>) oder vom Kiosk-Browser auf dem Kassengerät
 * selbst (http://127.0.0.1). Dort gibt es kein HTTPS, daher dürfen
 * weder Cookies als Secure markiert noch Anfragen per CSP auf
 * HTTPS umgeschrieben werden.
 */
class LocalNetwork
{
    public static function isPrivateHost(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        // 127.x: Kiosk-Browser (deploy/install.sh --kiosk)
        return str_starts_with($host, '127.')
            || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
    }

    public static function isLocalRequest(): bool
    {
        return self::isPrivateHost(request()->getHost());
    }
}
