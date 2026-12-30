<?php

namespace App\Services;

use App\Models\CashCount;
use App\Models\Club;
use App\Models\Device;
use App\Models\OrderItem;
use App\Models\OrderItemCancellation;
use App\Models\Payment;
use App\Models\User;
use App\Support\Features;
use App\Support\FestivalFigures;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Kellner-Endauswertung über einen oder mehrere Tage.
 *
 * Kellner = Gerät, sonst Benutzer (Kasse ohne Gerät), wie beim
 * Kassensturz. Boniert, storniert und Artikel zählen beim bonierenden,
 * Zahlungen beim kassierenden, Rabatte beim gewährenden Kellner.
 *
 * Vereinsfilter: Positionen des Vereins, vom Verein kassierte Zahlungen
 * und Kassenstürze seiner Geräte.
 */
class WaiterReport
{
    /** Buchungen ohne Gerät und Benutzer (Self-Order online). */
    public const NONE = 'none';

    /** Summierbare Spalten einer Kellnerzeile. */
    public const SUM_FIELDS = [
        'booked', 'cancelled', 'discounts',
        'paid', 'cash', 'card', 'voucher', 'helper', 'house', 'invoice',
        'deposit', 'tips', 'payments_count',
        'float', 'skimmed', 'cash_due', 'counted', 'difference',
    ];

    /**
     * @return array{
     *     rows: Collection<int, array<string, mixed>>,
     *     totals: array<string, int|float>,
     *     payments: Collection<int, Payment>,
     *     cancellations: Collection<int, OrderItemCancellation>,
     *     cash_counts: Collection<int, CashCount>,
     *     show_cash_counts: bool,
     * }
     */
    public function build(CarbonInterface $from, CarbonInterface $to, ?Club $club = null): array
    {
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];

        $items = OrderItem::query()->live()
            ->with(['product.category.group', 'payment'])
            // Tag der Bestellung, wie in der Tagesübersicht
            ->whereHas('order', fn ($query) => $query->whereBetween('created_at', $range))
            ->when($club, fn ($query) => $club->constrain($query, 'order_items.club_id'))
            ->get();

        $payments = Payment::query()->live()
            ->with(['order.table', 'items', 'helper'])
            ->whereBetween('created_at', $range)
            ->when($club, fn ($query) => $club->constrain($query, 'payments.club_id'))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $cancellations = OrderItemCancellation::query()
            ->with(['orderItem.product', 'orderItem.order.table'])
            ->whereBetween('cancelled_at', $range)
            ->whereHas('orderItem', fn ($query) => $query->live()
                ->when($club, fn ($q) => $club->constrain($q, 'order_items.club_id')))
            ->orderBy('cancelled_at')
            ->get();

        $showCashCounts = Features::enabled(Features::CASH_COUNTS);

        $counts = $showCashCounts
            ? CashCount::query()
                ->with('skims')
                ->whereDate('business_date', '>=', $from)
                ->whereDate('business_date', '<=', $to)
                ->orderBy('opened_at')
                ->get()
                ->filter(fn (CashCount $count) => ! $club || Club::resolveId($count->club_id) === $club->id)
                ->values()
            : collect();

        $byItem = $items->groupBy(fn (OrderItem $item) => self::key($item->device_id, $item->user_id));
        $byPayment = $payments->groupBy(fn (Payment $payment) => self::key($payment->device_id, $payment->user_id));
        $byCancellation = $cancellations->groupBy(fn (OrderItemCancellation $c) => self::key($c->orderItem->device_id, $c->orderItem->user_id));
        $byCount = $counts->groupBy(fn (CashCount $count) => self::key($count->device_id, $count->user_id));
        $byDiscount = $items
            ->filter(fn (OrderItem $item) => $item->list_price !== null && $item->open_quantity > 0)
            ->groupBy(fn (OrderItem $item) => self::key($item->discounted_by_device_id, $item->discounted_by_user_id));

        $keys = collect([$byItem, $byPayment, $byCancellation, $byCount, $byDiscount])
            ->flatMap(fn (Collection $groups) => $groups->keys())
            ->unique()
            ->values();

        $names = $this->names($keys, $counts);

        $rows = $keys
            ->map(fn (string $key) => $this->row(
                $key,
                $names[$key],
                $byItem->get($key, collect()),
                $byPayment->get($key, collect()),
                $byCancellation->get($key, collect()),
                $byDiscount->get($key, collect()),
                $byCount->get($key, collect()),
            ))
            ->sortBy([
                fn (array $a, array $b) => ($a['key'] === self::NONE) <=> ($b['key'] === self::NONE),
                fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']),
            ])
            ->values();

        $totals = [];

        foreach (self::SUM_FIELDS as $field) {
            $totals[$field] = round((float) $rows->sum($field), 2);
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
            'payments' => $payments,
            'cancellations' => $cancellations,
            'cash_counts' => $counts,
            'show_cash_counts' => $showCashCounts,
        ];
    }

    public static function key(?int $deviceId, ?int $userId): string
    {
        return match (true) {
            $deviceId !== null => 'd'.$deviceId,
            $userId !== null => 'u'.$userId,
            default => self::NONE,
        };
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @param  Collection<int, Payment>  $payments
     * @param  Collection<int, OrderItemCancellation>  $cancellations
     * @param  Collection<int, OrderItem>  $discounted
     * @param  Collection<int, CashCount>  $counts
     * @return array<string, mixed>
     */
    private function row(
        string $key,
        string $name,
        Collection $items,
        Collection $payments,
        Collection $cancellations,
        Collection $discounted,
        Collection $counts,
    ): array {
        // Pfand ist kein Umsatz, eingelöste Bons zählten schon beim Verkauf
        $sales = $items->reject(fn (OrderItem $item) => $item->is_deposit
            || $item->payment?->payment_method === Payment::VOUCHER);

        $method = fn (string $method): float => round((float) $payments->where('payment_method', $method)->sum('amount'), 2);

        $cash = $method(Payment::CASH);
        $voucher = $method(Payment::VOUCHER);
        $deposit = FestivalFigures::deposits($payments)['deposit_balance'];

        $counted = $counts->filter(fn (CashCount $count) => $count->isCounted());
        $float = round((float) $counts->sum('opening_float'), 2);
        $skimmed = round((float) $counts->sum(fn (CashCount $count) => $count->skimmedAmount()), 2);

        return [
            'key' => $key,
            'name' => $name,
            'booked' => round((float) $sales->sum(fn (OrderItem $item) => (float) $item->price * $item->open_quantity), 2),
            'cancelled' => round((float) $cancellations->sum(fn (OrderItemCancellation $c) => (float) $c->orderItem->price * $c->quantity), 2),
            'discounts' => round((float) $discounted->sum(fn (OrderItem $item) => $item->discount_amount), 2),
            'paid' => round((float) $payments->sum('amount') - $voucher - $deposit, 2),
            'cash' => $cash,
            'card' => $method(Payment::CARD),
            'voucher' => $voucher,
            'helper' => $method(Payment::HELPER),
            'house' => $method(Payment::HOUSE),
            'invoice' => $method(Payment::INVOICE),
            'deposit' => $deposit,
            'tips' => round((float) $payments->sum('tip_amount'), 2),
            'payments_count' => $payments->count(),
            'float' => $float,
            'skimmed' => $skimmed,
            // Wechselgeld und Bareinnahmen, die der Kellner noch abliefert
            'cash_due' => round($float + $cash - $skimmed, 2),
            'counted' => round((float) $counted->sum('counted_amount'), 2),
            'difference' => round((float) $counted->sum('difference'), 2),
            'count_status' => $this->countStatus($payments, $counts),
            'products' => $this->products($sales),
        ];
    }

    /**
     * counted = alles Bargeld gezählt, open = noch etwas zu zählen,
     * none = kein Bargeld und kein Wechselgeld.
     *
     * @param  Collection<int, Payment>  $payments
     * @param  Collection<int, CashCount>  $counts
     */
    private function countStatus(Collection $payments, Collection $counts): string
    {
        $cash = $payments->where('payment_method', Payment::CASH);

        if ($cash->isEmpty() && $counts->isEmpty()) {
            return 'none';
        }

        if ($counts->contains(fn (CashCount $count) => ! $count->isCounted())) {
            return 'open';
        }

        // Je Tag gilt die letzte Zählung; spätere Barzahlungen sind offen
        $lastCounts = $counts
            ->groupBy(fn (CashCount $count) => $count->business_date->toDateString())
            ->map(fn (Collection $day) => $day->max('counted_at'));

        $uncounted = $cash->contains(function (Payment $payment) use ($lastCounts): bool {
            $last = $lastCounts->get($payment->created_at->toDateString());

            return $last === null || $payment->created_at->gt($last);
        });

        return $uncounted ? 'open' : 'counted';
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return list<array{group: string, category: string, name: string, quantity: int, amount: float}>
     */
    private function products(Collection $items): array
    {
        return $items
            ->filter(fn (OrderItem $item) => $item->open_quantity > 0)
            ->groupBy(fn (OrderItem $item) => (int) $item->product_id)
            ->map(fn (Collection $group) => [
                'group' => $group->first()->product?->category?->group?->name ?? '–',
                'category' => $group->first()->product?->category?->name ?? 'Ohne Kategorie',
                'name' => $group->first()->product?->name ?? 'Gelöschtes Produkt',
                'quantity' => (int) $group->sum(fn (OrderItem $item) => $item->open_quantity),
                'amount' => round((float) $group->sum(fn (OrderItem $item) => (float) $item->price * $item->open_quantity), 2),
            ])
            ->sortBy([['amount', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, string>  $keys
     * @param  Collection<int, CashCount>  $counts
     * @return array<string, string>
     */
    private function names(Collection $keys, Collection $counts): array
    {
        $ids = fn (string $prefix) => $keys
            ->filter(fn (string $key) => $key !== self::NONE && $key[0] === $prefix)
            ->map(fn (string $key) => (int) substr($key, 1))
            ->all();

        $devices = Device::withTrashed()->whereKey($ids('d'))->pluck('name', 'id');
        $users = User::query()->whereKey($ids('u'))->pluck('name', 'id');

        return $keys->mapWithKeys(function (string $key) use ($devices, $users, $counts): array {
            if ($key === self::NONE) {
                return [$key => 'Ohne Gerät (z. B. Self Order)'];
            }

            $id = (int) substr($key, 1);
            $fallback = $counts->first(fn (CashCount $count) => self::key($count->device_id, $count->user_id) === $key)?->holder_name;

            return [$key => $key[0] === 'd'
                ? ($devices[$id] ?? $fallback ?? 'Gerät #'.$id)
                : ($users[$id] ?? $fallback ?? 'Benutzer #'.$id).' (ohne Gerät)'];
        })->all();
    }
}
