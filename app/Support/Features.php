<?php

namespace App\Support;

use App\Models\CashRegister;
use App\Models\Setting;

/**
 * Zuschaltbare Funktionen. Ausgeschaltete Funktionen verschwinden aus
 * dem Admin-Menü, ihre Seiten sind gesperrt und sie wirken nicht mehr
 * (z. B. keine Aktionspreise ohne Preisaktionen).
 *
 * Kartenzahlung und Self Ordering haben ihre Schalter in den eigenen
 * Abschnitten der Einstellungen, zählen aber ebenfalls als Funktion.
 */
final class Features
{
    public const HELPERS = 'helpers';

    public const PRICE_PROMOTIONS = 'price_promotions';

    public const EVENTS = 'events';

    public const CASH_COUNTS = 'cash_counts';

    public const RKSV = 'rksv';

    public const ACCOUNTING = 'accounting';

    public const CARD_PAYMENT = 'card_payment';

    public const SELF_ORDERING = 'self_ordering';

    /**
     * Schalter im Abschnitt „Funktionen“ der Einstellungen.
     *
     * @var array<string, array{label: string, description: string, default: bool}>
     */
    public const TOGGLES = [
        self::HELPERS => [
            'label' => 'Helfer',
            'description' => 'Helfer mit Verpflegungs-Kontingent und Helferkarten; an der Kasse „Als Helfer buchen“.',
            'default' => true,
        ],
        self::PRICE_PROMOTIONS => [
            'label' => 'Preisaktionen',
            'description' => 'Zeitlich begrenzte Aktionspreise, z. B. Happy Hour. Ausgeschaltet gelten immer die Normalpreise.',
            'default' => true,
        ],
        self::EVENTS => [
            'label' => 'Veranstaltungen',
            'description' => 'Gesamtauswertung über mehrere Tagesabschlüsse, z. B. für ein mehrtägiges Fest.',
            'default' => true,
        ],
        self::CASH_COUNTS => [
            'label' => 'Kassensturz',
            'description' => 'Wechselgeld je Kellner ausgeben und das Bargeld nach Betriebsende zählen.',
            'default' => true,
        ],
        self::RKSV => [
            'label' => 'RKSV (Registrierkasse)',
            'description' => 'Signierte Belege über A-Trust, je Verein unter Verwaltung → RKSV einzurichten.',
            'default' => false,
        ],
        self::ACCOUNTING => [
            'label' => 'Buchhaltungs-Export',
            'description' => 'Buchungen für den Steuerberater im Format BMD NTCS oder DATEV.',
            'default' => false,
        ],
    ];

    public static function settingKey(string $feature): string
    {
        return 'feature_'.$feature;
    }

    public static function enabled(string $feature): bool
    {
        return match ($feature) {
            self::CARD_PAYMENT => Setting::cardPaymentEnabled(),
            self::SELF_ORDERING => Setting::selfOrderingEnabled(),
            self::RKSV => Setting::boolean(self::settingKey(self::RKSV), false) || self::lockedReason(self::RKSV) !== null,
            default => Setting::boolean(self::settingKey($feature), self::TOGGLES[$feature]['default'] ?? true),
        };
    }

    /**
     * Grund, warum sich eine Funktion nicht ausschalten lässt (oder null).
     */
    public static function lockedReason(string $feature): ?string
    {
        // auch geschlossene Kassen: ihr DEP muss abrufbar bleiben
        if ($feature === self::RKSV && CashRegister::query()->exists()) {
            return 'Es gibt bereits eine RKSV-Kasse (ihr DEP muss abrufbar bleiben).';
        }

        return null;
    }

    public static function label(string $feature): string
    {
        return self::TOGGLES[$feature]['label'] ?? match ($feature) {
            self::CARD_PAYMENT => 'Kartenzahlung',
            self::SELF_ORDERING => 'Self Ordering',
            default => $feature,
        };
    }
}
