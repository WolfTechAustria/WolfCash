<?php

namespace App\Support;

use App\Models\Club;
use App\Models\OrderItem;
use App\Models\Payment;
use Illuminate\Support\Collection;

/**
 * Kennzahlen des Festbetriebs für Tagesübersicht und Tagesabschluss:
 * Pfand (kein Umsatz), Helfer-Verpflegung, Rabatte, Trinkgeld und
 * Preisaktionen.
 */
class FestivalFigures
{
    /**
     * Trinkgeld (Kartenzahlung) je Kellner: Gerät, sonst Benutzer.
     * Kein Umsatz; gehört dem Kellner bzw. der Kasse.
     *
     * @param  Collection<int, Payment>  $payments  mit device, user
     * @return list<array{key: string, name: string, club_id: int, amount: float, count: int}>
     */
    public static function tips(Collection $payments): array
    {
        return $payments
            ->filter(fn (Payment $payment) => (float) $payment->tip_amount > 0)
            ->groupBy(fn (Payment $payment) => ($payment->device_id ? 'd'.$payment->device_id : ($payment->user_id ? 'u'.$payment->user_id : 'x')).'-'.Club::resolveId($payment->club_id))
            ->map(fn (Collection $group, string $key) => [
                'key' => $key,
                'name' => $group->first()->device?->name
                    ?? $group->first()->user?->name
                    ?? 'Ohne Gerät',
                'club_id' => Club::resolveId($group->first()->club_id),
                'amount' => round((float) $group->sum('tip_amount'), 2),
                'count' => $group->count(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Umsatz je Steuersatz und Verein (nur Vereine, die Umsatzsteuer
     * ausweisen): bezahlte, nicht stornierte Positionen inkl. Pfand.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return list<array{club_id: int, rate: float, letter: string, gross: float, net: float, tax: float}>
     */
    public static function taxes(Collection $items): array
    {
        $liable = Club::ordered()->filter(fn (Club $club) => (bool) $club->vat_liable)->pluck('id')->all();

        if ($liable === []) {
            return [];
        }

        return $items
            ->filter(fn (OrderItem $item) => $item->paid_at !== null
                && $item->open_quantity > 0
                && in_array(Club::resolveId($item->club_id), $liable, true))
            ->groupBy(fn (OrderItem $item) => Club::resolveId($item->club_id))
            ->flatMap(fn (Collection $group, $clubId) => array_map(
                fn (array $row) => ['club_id' => (int) $clubId, ...$row],
                TaxBreakdown::fromLines($group->map(fn (OrderItem $item) => [
                    'gross' => (float) $item->price * $item->open_quantity,
                    'rate' => $item->tax_rate,
                ]))
            ))
            ->values()
            ->all();
    }

    /**
     * Verkäufe zum Aktionspreis je Preisaktion: Stück, Umsatz und
     * Nachlass gegenüber dem Normalpreis.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return list<array{name: string, club_id: int, quantity: int, revenue: float, savings: float}>
     */
    public static function promotions(Collection $items): array
    {
        return $items
            ->filter(fn (OrderItem $item) => $item->regular_price !== null && $item->open_quantity > 0 && ! $item->is_deposit)
            ->groupBy(fn (OrderItem $item) => ($item->promotion_name ?? 'Preisaktion').'|'.Club::resolveId($item->club_id))
            ->map(fn (Collection $group) => [
                'name' => $group->first()->promotion_name ?? 'Preisaktion',
                'club_id' => Club::resolveId($group->first()->club_id),
                'quantity' => (int) $group->sum(fn (OrderItem $item) => $item->open_quantity),
                'revenue' => round((float) $group->sum(fn (OrderItem $item) => (float) $item->price * $item->open_quantity), 2),
                'savings' => round((float) $group->sum(fn (OrderItem $item) => ((float) $item->regular_price - (float) $item->price) * $item->open_quantity), 2),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Pfand in den Positionen dieser Zahlungen: eingenommen (positiv)
     * und ausbezahlt bzw. verrechnet (Rückgaben, negativ).
     *
     * @param  Collection<int, Payment>  $payments  mit items
     * @return array{deposit_collected: float, deposit_returned: float, deposit_balance: float}
     */
    public static function deposits(Collection $payments): array
    {
        $collected = 0.0;
        $returned = 0.0;

        foreach ($payments as $payment) {
            foreach ($payment->items as $item) {
                if (! $item->is_deposit) {
                    continue;
                }

                $value = (float) $item->price * $item->open_quantity;

                $value >= 0 ? $collected += $value : $returned -= $value;
            }
        }

        return [
            'deposit_collected' => round($collected, 2),
            'deposit_returned' => round($returned, 2),
            'deposit_balance' => round($collected - $returned, 2),
        ];
    }

    /**
     * Pfandanteil (netto) einer Zahlung.
     */
    public static function depositShare(Payment $payment): float
    {
        $items = $payment->relationLoaded('items') ? $payment->items : $payment->items()->get();

        return round((float) $items
            ->filter(fn (OrderItem $item) => $item->is_deposit)
            ->sum(fn (OrderItem $item) => (float) $item->price * $item->open_quantity), 2);
    }

    /**
     * Helfer-Buchungen je Helfer.
     *
     * @param  Collection<int, Payment>  $payments  mit helper
     * @return list<array{helper_id: ?int, name: string, club_id: int, amount: float, count: int}>
     */
    public static function helpers(Collection $payments): array
    {
        return $payments
            ->where('payment_method', Payment::HELPER)
            ->groupBy(fn (Payment $payment) => (int) $payment->helper_id)
            ->map(fn (Collection $group) => [
                'helper_id' => $group->first()->helper_id,
                'name' => $group->first()->helper?->name ?? 'Gelöschter Helfer',
                'club_id' => Club::resolveId($group->first()->club_id),
                'amount' => round((float) $group->sum('amount'), 2),
                'count' => $group->count(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Rabattierte Positionen.
     *
     * @param  Collection<int, OrderItem>  $items  mit product, order.table
     * @return list<array{order_item_id: int, table_number: mixed, product_name: string, club_id: int, quantity: int, percent: int, list_price: float, price: float, amount: float, reason: ?string, origin: ?string, discounted_at: ?string}>
     */
    public static function discounts(Collection $items): array
    {
        return $items
            ->filter(fn (OrderItem $item) => $item->list_price !== null && $item->open_quantity > 0)
            ->map(fn (OrderItem $item) => [
                'order_item_id' => $item->id,
                'table_number' => $item->order?->table?->number,
                'product_name' => $item->product?->name ?? 'Unbekanntes Produkt',
                'club_id' => Club::resolveId($item->club_id),
                'quantity' => $item->open_quantity,
                'percent' => (int) $item->discount_percent,
                'list_price' => (float) $item->list_price,
                'price' => (float) $item->price,
                'amount' => $item->discount_amount,
                'reason' => $item->discount_reason,
                'origin' => $item->origin_label,
                'discounted_at' => $item->discounted_at?->toIso8601String(),
            ])
            ->sortBy('discounted_at')
            ->values()
            ->all();
    }
}
