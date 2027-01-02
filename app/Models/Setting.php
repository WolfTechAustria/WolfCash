<?php

namespace App\Models;

use App\Enums\PrintTextSize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public const RECEIPT_AUTOMATIC_PRINTING_ENABLED =
        'receipt_automatic_printing_enabled';

    public const RECEIPT_REPRINTING_ENABLED =
        'receipt_reprinting_enabled';

    public const SELF_ORDERING_ENABLED =
        'self_ordering_enabled';

    public const SELF_ORDERING_TITLE =
        'self_ordering_title';

    public const SELF_ORDERING_SUBTITLE =
        'self_ordering_subtitle';

    public const CARD_PAYMENT_ENABLED =
        'card_payment_enabled';

    public const VOUCHER_PAYMENT_ENABLED =
        'voucher_payment_enabled';

    public const DISCOUNTS_ENABLED =
        'discounts_enabled';

    public const TIPS_ENABLED =
        'tips_enabled';

    /** Abholbereite Nummern nach so vielen Minuten ausblenden (0 = nie). */
    public const PICKUP_READY_MINUTES =
        'pickup_ready_minutes';

    /** Hinweis zum Abschöpfen ab so viel Bargeld in € (0 = aus). */
    public const CASH_SKIM_LIMIT =
        'cash_skim_limit';

    public const TERMINAL_TIPS_ENABLED =
        'terminal_tips_enabled';

    public const TERMINAL_TIP_RATES =
        'terminal_tip_rates';

    public const RECEIPT_TITLE =
        'receipt_title';

    public const RECEIPT_INTRO =
        'receipt_intro';

    public const RECEIPT_PRINTER_ID =
        'receipt_printer_id';

    /*
     * Verein, der Online-Zahlungen der Self-Order kassiert (leer =
     * Standardverein). Einzelne Tische können abweichen.
     */
    public const SELF_ORDER_CLUB_ID =
        'self_order_club_id';

    public const STATIONARY_PRINTER_ID =
        'stationary_printer_id';

    public const PRINT_TABLE_TEXT_SIZE =
        'print_table_text_size';

    public const PRINT_PRODUCT_TEXT_SIZE =
        'print_product_text_size';

    /** Fortschritt des Einrichtungs-Assistenten (JSON), siehe SetupProgress. */
    public const SETUP_PROGRESS =
        'setup_progress';

    /*
     * Software-Updates. Bewusst nicht in keys(): Ein System-Reset vor
     * einer neuen Veranstaltung soll die Update-Konfiguration behalten.
     */
    public const UPDATE_CHECK_ENABLED =
        'update_check_enabled';

    public const UPDATE_AUTO_INSTALL =
        'update_auto_install';

    /**
     * Alle bekannten Schlüssel, z. B. für den System-Reset.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return [
            static::RECEIPT_AUTOMATIC_PRINTING_ENABLED,
            static::RECEIPT_REPRINTING_ENABLED,
            static::SELF_ORDERING_ENABLED,
            static::SELF_ORDERING_TITLE,
            static::SELF_ORDERING_SUBTITLE,
            static::CARD_PAYMENT_ENABLED,
            static::VOUCHER_PAYMENT_ENABLED,
            static::DISCOUNTS_ENABLED,
            static::TIPS_ENABLED,
            static::PICKUP_READY_MINUTES,
            static::CASH_SKIM_LIMIT,
            static::TERMINAL_TIPS_ENABLED,
            static::TERMINAL_TIP_RATES,
            static::RECEIPT_TITLE,
            static::RECEIPT_INTRO,
            static::RECEIPT_PRINTER_ID,
            static::STATIONARY_PRINTER_ID,
            static::PRINT_TABLE_TEXT_SIZE,
            static::PRINT_PRODUCT_TEXT_SIZE,
            static::SELF_ORDER_CLUB_ID,
            static::SETUP_PROGRESS,
        ];
    }

    protected $fillable = [
        'key',
        'value',
    ];

    public static function valueOf(
        string $key,
        mixed $default = null
    ): mixed {
        return Cache::remember(
            'setting:'.$key,
            now()->addHour(),
            fn () => static::query()
                ->where('key', $key)
                ->value('value') ?? $default
        );
    }

    public static function boolean(
        string $key,
        bool $default = false
    ): bool {
        return filter_var(
            static::valueOf(
                $key,
                $default ? '1' : '0'
            ),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    public static function putValue(
        string $key,
        mixed $value
    ): void {
        static::query()->updateOrCreate(
            [
                'key' => $key,
            ],
            [
                'value' => match (true) {
                    is_bool($value) =>
                    $value ? '1' : '0',

                    $value === null =>
                    null,

                    default =>
                    (string) $value,
                },
            ]
        );

        Cache::forget('setting:'.$key);
    }

    public static function automaticReceiptPrintingEnabled(): bool
    {
        return static::boolean(
            static::RECEIPT_AUTOMATIC_PRINTING_ENABLED,
            true
        );
    }

    public static function receiptReprintingEnabled(): bool
    {
        return static::boolean(
            static::RECEIPT_REPRINTING_ENABLED,
            true
        );
    }

    public static function cardPaymentEnabled(): bool
    {
        return static::boolean(
            static::CARD_PAYMENT_ENABLED,
            true
        );
    }

    public static function receiptTitle(): string
    {
        return trim((string) static::valueOf(static::RECEIPT_TITLE, ''));
    }

    public static function receiptIntro(): string
    {
        return trim((string) static::valueOf(static::RECEIPT_INTRO, ''));
    }

    /*
     * Im Admin gewählter Drucker; die .env-Werte bleiben als Rückfall
     * für bestehende Installationen erhalten.
     */
    public static function receiptPrinterId(): int
    {
        return (int) (
            static::valueOf(static::RECEIPT_PRINTER_ID)
            ?: config('printing.receipt_printer_id', 0)
        );
    }

    public static function stationaryPrinterId(): int
    {
        return (int) (
            static::valueOf(static::STATIONARY_PRINTER_ID)
            ?: config('printing.stationary_order_printer_id', 0)
        );
    }

    public static function printTableTextSize(): PrintTextSize
    {
        return PrintTextSize::tryFrom(
            (string) static::valueOf(static::PRINT_TABLE_TEXT_SIZE)
        ) ?? PrintTextSize::Normal;
    }

    public static function printProductTextSize(): PrintTextSize
    {
        return PrintTextSize::tryFrom(
            (string) static::valueOf(static::PRINT_PRODUCT_TEXT_SIZE)
        ) ?? PrintTextSize::Normal;
    }

    public static function voucherPaymentEnabled(): bool
    {
        return static::boolean(
            static::VOUCHER_PAYMENT_ENABLED,
            true
        );
    }

    /**
     * Rabatte (inkl. Freigetränk) an der Kasse, immer mit Begründung.
     */
    public static function discountsEnabled(): bool
    {
        return static::boolean(
            static::DISCOUNTS_ENABLED,
            true
        );
    }

    /**
     * Trinkgeld bei Kartenzahlung in der Kassa eingeben.
     */
    public static function pickupReadyMinutes(): int
    {
        return max(0, min(240, (int) static::valueOf(static::PICKUP_READY_MINUTES, 10)));
    }

    /**
     * Bargeld je Kellner, ab dem die Kasse zum Abschöpfen auffordert
     * (0 = kein Hinweis). Gehört zur Funktion Kassensturz.
     */
    public static function cashSkimLimit(): int
    {
        return max(0, (int) static::valueOf(static::CASH_SKIM_LIMIT, 0));
    }

    public static function tipsEnabled(): bool
    {
        return static::boolean(static::TIPS_ENABLED, true);
    }

    /**
     * Trinkgeld-Auswahl am SumUp-Terminal anbieten.
     */
    public static function terminalTipsEnabled(): bool
    {
        return static::boolean(static::TERMINAL_TIPS_ENABLED, false);
    }

    /**
     * Genau drei verschiedene Prozentsätze (1–100) für das Terminal.
     *
     * @return list<int>
     */
    public static function terminalTipRates(): array
    {
        return static::parseTipRates((string) static::valueOf(static::TERMINAL_TIP_RATES, '5,10,15')) ?? [5, 10, 15];
    }

    /**
     * @return list<int>|null null = ungültig
     */
    public static function parseTipRates(string $value): ?array
    {
        $rates = collect(preg_split('/[\s,;]+/', trim($value)) ?: [])
            ->filter(fn ($rate) => $rate !== '')
            ->map(fn ($rate) => is_numeric($rate) ? (int) $rate : -1)
            ->unique()
            ->sort()
            ->values();

        if ($rates->count() !== 3 || $rates->contains(fn (int $rate) => $rate < 1 || $rate > 100)) {
            return null;
        }

        return $rates->all();
    }

    public static function updateCheckEnabled(): bool
    {
        return static::boolean(
            static::UPDATE_CHECK_ENABLED,
            true
        );
    }

    /*
     * Automatisch installieren setzt die nächtliche Prüfung voraus.
     */
    public static function updateAutoInstall(): bool
    {
        return static::updateCheckEnabled()
            && static::boolean(static::UPDATE_AUTO_INSTALL, false);
    }

    /**
     * Gespeicherte Vereins-ID (NULL = Standardverein).
     */
    public static function selfOrderClubId(): ?int
    {
        return Club::normalizeId(static::valueOf(static::SELF_ORDER_CLUB_ID));
    }

    public static function selfOrderingEnabled(): bool
    {
        return static::boolean(
            static::SELF_ORDERING_ENABLED,
            false
        );
    }

    public static function selfOrderingTitle(): string
    {
        return (string) static::valueOf(
            static::SELF_ORDERING_TITLE,
            'Direkt bestellen'
        );
    }

    public static function selfOrderingSubtitle(): string
    {
        return (string) static::valueOf(
            static::SELF_ORDERING_SUBTITLE,
            'Scannen · Bestellen · Bezahlen'
        );
    }
}
