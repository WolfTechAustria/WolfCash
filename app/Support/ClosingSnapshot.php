<?php

namespace App\Support;

use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Payment;
use App\Models\User;
use App\Services\ClubSettlement;

/**
 * Sicht auf den Snapshot eines Tagesabschlusses, für Vereins-Benutzer
 * auf ihren Verein eingeschränkt: eigene Positionen und Stornos, vom
 * Verein kassierte Zahlungen, eigene Zeile der Vereinsabrechnung und
 * die Verrechnungen, an denen der Verein beteiligt ist.
 */
class ClosingSnapshot
{
    /**
     * Snapshot für den angemeldeten Benutzer.
     *
     * @return array<string, mixed>
     */
    public static function for(DailyClosing $closing, ?User $user): array
    {
        $snapshot = $closing->snapshot ?? [];
        $club = $user?->restrictedClub();

        return $club ? self::forClub($snapshot, $club) : $snapshot;
    }

    /**
     * Mehr als ein Verein in diesem Abschluss? Dann zeigen Seite und PDF
     * die Abrechnung je Verein.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public static function hasClubs(array $snapshot): bool
    {
        return count($snapshot['clubs']['clubs'] ?? []) > 1
            || ($snapshot['clubs']['transfers'] ?? []) !== [];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function forClub(array $snapshot, Club $club): array
    {
        $clubId = $club->id;

        /*
         * Abschlüsse vor den Vereinen gehören vollständig dem
         * Standardverein.
         */
        if ((int) ($snapshot['version'] ?? 1) < 2) {
            return $club->is_default ? $snapshot : self::empty($snapshot, $club);
        }

        $allItems = collect($snapshot['orders'] ?? [])->flatMap(fn (array $order) => $order['items'] ?? []);

        $voucherPaymentIds = collect($snapshot['payments'] ?? [])
            ->where('payment_method', Payment::VOUCHER)
            ->pluck('id')
            ->all();

        $orders = collect($snapshot['orders'] ?? [])
            ->map(function (array $order) use ($clubId): array {
                $order['items'] = array_values(array_filter(
                    $order['items'] ?? [],
                    fn (array $item) => (int) ($item['club_id'] ?? 0) === $clubId
                ));

                return $order;
            })
            ->filter(fn (array $order) => $order['items'] !== [])
            ->values();

        $payments = collect($snapshot['payments'] ?? [])
            ->filter(fn (array $payment) => (int) ($payment['club_id'] ?? 0) === $clubId)
            ->values();

        $cancellations = collect($snapshot['cancellations'] ?? [])
            ->filter(fn (array $cancellation) => (int) ($cancellation['club_id'] ?? 0) === $clubId)
            ->values();

        $settlement = ClubSettlement::only($snapshot['clubs'] ?? [], $clubId);
        $row = $settlement['clubs'][0] ?? null;

        $items = $orders->flatMap(fn (array $order) => $order['items']);

        // Mit Bon bezahlte Positionen sind bereits beim Bon-Verkauf Umsatz.
        $counted = $items->reject(fn (array $item) => in_array($item['payment_id'] ?? null, $voucherPaymentIds, true));

        $open = fn (array $item) => max(0, (int) $item['quantity'] - (int) ($item['cancelled_quantity'] ?? 0));

        // Pfand ist kein Umsatz
        $counted = $counted->reject(fn (array $item) => ! empty($item['is_deposit']));

        // Pfand der vom Verein kassierten Zahlungen
        $paymentIds = $payments->pluck('id')->all();
        $depositValues = $allItems
            ->filter(fn (array $item) => ! empty($item['is_deposit']) && in_array($item['payment_id'] ?? null, $paymentIds, true))
            ->map(fn (array $item) => (float) $item['price'] * $open($item));
        $depositCollected = round($depositValues->filter(fn ($v) => $v > 0)->sum(), 2);
        $depositReturned = round(-$depositValues->filter(fn ($v) => $v < 0)->sum(), 2);

        $filterClub = fn (string $key) => array_values(array_filter(
            $snapshot[$key] ?? [],
            fn (array $row) => (int) ($row['club_id'] ?? 0) === $clubId
        ));

        $snapshot['helpers'] = $filterClub('helpers');
        $snapshot['discounts'] = $filterClub('discounts');
        $snapshot['cash_counts'] = $filterClub('cash_counts');
        $snapshot['tips'] = $filterClub('tips');
        $snapshot['promotions'] = $filterClub('promotions');
        $snapshot['taxes'] = $filterClub('taxes');

        $snapshot['summary'] = array_merge($snapshot['summary'] ?? [], [
            'orders_total' => $orders->count(),
            'orders_paid' => $orders->where('status', 'paid')->count(),
            'orders_cancelled' => $orders->where('status', 'cancelled')->count(),
            'gross_amount' => round($counted->sum(fn (array $item) => (float) $item['price'] * (int) $item['quantity']), 2),
            'cancelled_amount' => round($cancellations->sum(fn (array $c) => (float) $c['price'] * (int) $c['quantity']), 2),
            'payable_amount' => round($counted->sum(fn (array $item) => (float) $item['price'] * $open($item)), 2),
            // Umsatz des Vereins (sein Anteil an allen Zahlungen, ohne Bons)
            'paid_amount' => (float) ($row['revenue'] ?? 0),
            // Vom Verein eingenommen
            'cash_amount' => (float) ($row['cash'] ?? 0),
            'card_amount' => (float) ($row['card'] ?? 0),
            'voucher_amount' => (float) ($row['voucher'] ?? 0),
            'helper_amount' => (float) ($row['helper'] ?? 0),
            'discount_amount' => round(collect($snapshot['discounts'])->sum('amount'), 2),
            'deposit_collected' => $depositCollected,
            'deposit_returned' => $depositReturned,
            'deposit_balance' => round($depositCollected - $depositReturned, 2),
            'cash_difference' => round(collect($snapshot['cash_counts'])->sum('difference'), 2),
            'tip_amount' => round(collect($snapshot['tips'])->sum('amount'), 2),
            'promotion_savings' => round(collect($snapshot['promotions'])->sum('savings'), 2),
            'payments_count' => $payments->count(),
            'cancellations_count' => $cancellations->count(),
            'cancelled_quantity' => (int) $cancellations->sum('quantity'),
        ]);

        $snapshot['orders'] = $orders->all();
        $snapshot['payments'] = $payments->all();
        $snapshot['cancellations'] = $cancellations->all();
        $snapshot['clubs'] = $settlement;
        $snapshot['club_filter'] = ['id' => $club->id, 'name' => $club->name];

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private static function empty(array $snapshot, Club $club): array
    {
        $summary = array_map(fn ($value) => is_int($value) ? 0 : 0.0, $snapshot['summary'] ?? []);

        return array_merge($snapshot, [
            'summary' => $summary,
            'orders' => [],
            'payments' => [],
            'cancellations' => [],
            'clubs' => ['clubs' => [], 'transfers' => []],
            'helpers' => [],
            'discounts' => [],
            'cash_counts' => [],
            'tips' => [],
            'promotions' => [],
            'taxes' => [],
            'club_filter' => ['id' => $club->id, 'name' => $club->name],
        ]);
    }
}
