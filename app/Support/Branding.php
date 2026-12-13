<?php

namespace App\Support;

/**
 * Anzeigename der Installation (deploy/install.sh fragt ihn ab,
 * WOLFCASH_SERVER_NAME bzw. APP_NAME). Derselbe Name steht im
 * Einrichtungs-QR-Code der App und in der mDNS-Ankündigung.
 * „WolfCash“ bleibt als Produktname daneben sichtbar.
 */
class Branding
{
    public const PRODUCT = 'WolfCash';

    public static function name(): string
    {
        $name = trim((string) config('discovery.server_name'));

        return $name !== '' ? $name : self::PRODUCT;
    }

    /**
     * Eigener Name gesetzt (nicht nur „WolfCash“).
     */
    public static function hasCustomName(): bool
    {
        return strcasecmp(self::name(), self::PRODUCT) !== 0;
    }

    /**
     * Fenstertitel, z. B. „Gasthaus Huber · WolfCash“.
     */
    public static function title(?string $page = null): string
    {
        $parts = array_filter([
            $page,
            self::hasCustomName() ? self::name() : null,
            self::PRODUCT,
        ]);

        return implode(' · ', $parts);
    }
}
