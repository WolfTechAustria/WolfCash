<?php

namespace App\Support;

use App\Http\Middleware\EnsureFloorDevice;
use App\Models\Device;

/**
 * Trainingsmodus je Gerät.
 *
 * Die Kassenoberflächen (Kellner-Kasse, Stationärkasse, Abrechnung)
 * melden das bedienende Gerät mit enterFor() an. Ab dann
 * - sehen sie nur Bestellungen ihres Modus (Training oder echt),
 * - werden neue Bestellungen, Positionen und Zahlungen entsprechend
 *   gekennzeichnet.
 *
 * Alle anderen Stellen (Küchenmonitor, Druck, Warteschlange) sehen
 * beides; Berichte schließen Trainingsdaten mit live() aus.
 */
class Training
{
    private static ?bool $mode = null;

    public static function enterFor(?Device $device): void
    {
        self::$mode = (bool) $device?->training_mode;
    }

    public static function enterForRequest(): void
    {
        self::enterFor(EnsureFloorDevice::resolveDevice(request()));
    }

    /**
     * Für Tests und Hintergrundaufgaben: Modus ausdrücklich setzen
     * (null = kein Filter).
     */
    public static function set(?bool $mode): void
    {
        self::$mode = $mode;
    }

    /** Bedient gerade ein Gerät im Trainingsmodus? */
    public static function active(): bool
    {
        return self::$mode === true;
    }

    /** null = kein Filter, sonst der Modus der Kassenoberfläche. */
    public static function mode(): ?bool
    {
        return self::$mode;
    }
}
