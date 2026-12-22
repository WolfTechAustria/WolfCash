<?php

namespace App\Support;

/**
 * Umsatz je Steuersatz aus Bruttobeträgen.
 *
 * Je Satz werden die Bruttobeträge summiert und erst dann Netto und
 * USt berechnet (auf Cent gerundet), wie auf Belegen üblich.
 */
class TaxBreakdown
{
    /**
     * @param  iterable<array{gross: float|int|string, rate: float|int|string|null}>  $lines
     * @return array<int, array{rate: float, letter: string, gross: float, net: float, tax: float}>
     */
    public static function fromLines(iterable $lines): array
    {
        $gross = [];

        foreach ($lines as $line) {
            $key = TaxRate::key($line['rate'] ?? null);
            $gross[$key] = ($gross[$key] ?? 0) + (float) $line['gross'];
        }

        $rows = [];

        // feste Reihenfolge A, B, C, D
        foreach (array_keys(TaxRate::LETTERS) as $key) {
            if (! array_key_exists((string) $key, $gross)) {
                continue;
            }

            $rows[] = self::row((float) $key, $gross[(string) $key]);
        }

        // unbekannte Sätze (sollte nicht vorkommen) hinten anhängen
        foreach ($gross as $key => $sum) {
            if (! array_key_exists((string) $key, TaxRate::LETTERS)) {
                $rows[] = self::row((float) $key, $sum);
            }
        }

        return array_values(array_filter($rows, fn (array $row) => abs($row['gross']) >= 0.005));
    }

    /**
     * Mehrere Aufstellungen zusammenführen (z. B. Tage einer Veranstaltung).
     *
     * @param  iterable<array<int, array{rate: float, gross: float}>>  $breakdowns
     */
    public static function merge(iterable $breakdowns): array
    {
        $lines = [];

        foreach ($breakdowns as $breakdown) {
            foreach ($breakdown ?? [] as $row) {
                $lines[] = ['gross' => $row['gross'], 'rate' => $row['rate']];
            }
        }

        return self::fromLines($lines);
    }

    /** @param  array<int, array{gross: float, net: float, tax: float}>  $rows */
    public static function totals(array $rows): array
    {
        return [
            'gross' => round(array_sum(array_column($rows, 'gross')), 2),
            'net' => round(array_sum(array_column($rows, 'net')), 2),
            'tax' => round(array_sum(array_column($rows, 'tax')), 2),
        ];
    }

    private static function row(float $rate, float $gross): array
    {
        $gross = round($gross, 2);
        $net = round($gross / (1 + $rate / 100), 2);

        return [
            'rate' => $rate,
            'letter' => TaxRate::letter($rate),
            'gross' => $gross,
            'net' => $net,
            'tax' => round($gross - $net, 2),
        ];
    }
}
