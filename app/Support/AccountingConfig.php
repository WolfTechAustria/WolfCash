<?php

namespace App\Support;

use App\Models\Club;

/**
 * Einstellungen des Buchhaltungs-Exports eines Vereins (clubs.accounting).
 *
 * Kontonummern sind Vorschläge nach österreichischem Kontenrahmen. Wo es
 * keine übliche Nummer gibt, bleibt das Feld leer; der Export verlangt das
 * Konto erst, wenn es dafür eine Buchung gibt.
 */
final class AccountingConfig
{
    public const BMD = 'bmd';

    public const DATEV = 'datev';

    public const FORMATS = [
        self::BMD => 'BMD NTCS',
        self::DATEV => 'DATEV',
    ];

    public const ACCOUNTS = [
        'cash' => 'Kassa',
        'card' => 'Kartenzahlungen (SumUp)',
        'invoice' => 'Forderungen (Zahlung auf Rechnung)',
        'revenue_20' => 'Erlöse 20 %',
        'revenue_10' => 'Erlöse 10 %',
        'revenue_13' => 'Erlöse 13 %',
        'revenue_0' => 'Erlöse 0 %',
        'revenue_none' => 'Erlöse ohne Umsatzsteuer',
        'deposit' => 'Pfand',
        'tips' => 'Trinkgeld (Karte)',
        'clearing' => 'Verrechnung mit anderen Vereinen',
        'cash_difference' => 'Kassendifferenzen',
    ];

    /** Steuersätze mit eigenem Steuercode */
    public const TAX_RATES = ['20', '10', '13', '0'];

    /** @param  array<string, mixed>  $values */
    private function __construct(public readonly array $values) {}

    public static function for(Club $club): self
    {
        $stored = $club->accounting ?? [];
        $defaults = self::defaults($stored['format'] ?? self::BMD);

        return new self([
            ...$defaults,
            ...$stored,
            'accounts' => [...$defaults['accounts'], ...($stored['accounts'] ?? [])],
            // array_replace statt Spread: die Schlüssel sind Zahlen
            'tax_codes' => array_replace($defaults['tax_codes'], $stored['tax_codes'] ?? []),
        ]);
    }

    /** @return array<string, mixed> */
    public static function defaults(string $format): array
    {
        $datev = $format === self::DATEV;

        return [
            'format' => $datev ? self::DATEV : self::BMD,
            'accounts' => [
                'cash' => '2700',
                'card' => $datev ? '2882' : '2890',
                'invoice' => '2000',
                'revenue_20' => '4000',
                'revenue_10' => $datev ? '4100' : '4010',
                'revenue_13' => $datev ? '4120' : '4020',
                'revenue_0' => '4050',
                'revenue_none' => '',
                'deposit' => '',
                'tips' => '',
                'clearing' => '',
                'cash_difference' => '',
            ],
            // BMD: Code 1 = Umsatzsteuer, der Satz steht extra. DATEV: Schlüssel laut SKR 07.
            'tax_codes' => $datev
                ? ['20' => '3', '10' => '2', '13' => '4', '0' => '']
                : ['20' => '1', '10' => '1', '13' => '1', '0' => ''],
            'automatic_accounts' => true,
            'symbol' => 'KA',
            'consultant' => '',
            'client' => '',
            'account_length' => 4,
            'fiscal_month' => 1,
        ];
    }

    public function format(): string
    {
        return $this->values['format'];
    }

    public function account(string $key): string
    {
        return (string) ($this->values['accounts'][$key] ?? '');
    }

    /** Erlöskonto-Schlüssel eines Steuersatzes (null = ohne Umsatzsteuer). */
    public static function revenueKey(?float $rate): string
    {
        return 'revenue_'.($rate === null ? 'none' : TaxRate::key($rate));
    }

    public function taxCode(?float $rate): string
    {
        return $rate === null ? '' : (string) ($this->values['tax_codes'][TaxRate::key($rate)] ?? '');
    }
}
