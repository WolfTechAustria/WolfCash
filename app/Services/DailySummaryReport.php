<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCancellation;
use App\Models\Payment;
use App\Support\FestivalFigures;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Kennzahlen der Tagesübersicht, optional auf ein Gerät eingeschränkt.
 * Wird von der Admin-Seite und vom PDF-Export gemeinsam genutzt, damit
 * beide dieselben Zahlen zeigen.
 *
 * Gerätezuordnung: Zahlungen zählen für das Gerät, mit dem kassiert
 * wurde (payments.device_id), Positionen und Stornos für das Gerät,
 * mit dem boniert wurde (order_items.device_id).
 *
 * Vereinsfilter: Positionen und Stornos des Vereins (order_items.club_id),
 * vom Verein kassierte Zahlungen (payments.club_id); „Bezahlt“ ist dann
 * der Umsatz des Vereins laut Verrechnung.
 */
class DailySummaryReport
{
    /**
     * Filterwert für Zahlungen/Positionen ohne Gerät
     * (z. B. Self-Order online oder Admin).
     */
    public const NO_DEVICE = 'none';

    /**
     * @return array{
     *     summary: array<string, int|float>,
     *     openOrders: Collection<int, Order>,
     *     payments: Collection<int, Payment>,
     *     devices: Collection<int, array<string, mixed>>,
     *     deviceLabel: ?string,
     *     clubs: array{clubs: list<array<string, mixed>>, transfers: list<array<string, mixed>>},
     *     clubLabel: ?string,
     * }
     */
    public function build(CarbonInterface $date, string $device = '', ?Club $club = null): array
    {
        $orders = Order::query()->live()
            ->whereDate('created_at', $date)
            ->with(['table', 'items.payment', 'items.product', 'items.device', 'items.user', 'payments'])
            ->get();

        $payments = Payment::query()->live()
            ->whereDate('created_at', $date)
            ->with(['order.table', 'order.items', 'items', 'device', 'user', 'helper'])
            ->latest('created_at')
            ->get();

        $cancellations = OrderItemCancellation::query()->whereHas('orderItem', fn ($q) => $q->live())
            ->whereDate('cancelled_at', $date)
            ->with('orderItem')
            ->get();

        $settlement = app(ClubSettlement::class)->build($payments);

        if ($club) {
            $settlement = ClubSettlement::only($settlement, $club->id);

            $inClub = fn (?int $clubId): bool => Club::resolveId($clubId) === $club->id;

            $orders = $orders
                ->map(function (Order $order) use ($inClub): Order {
                    $order->setRelation(
                        'items',
                        $order->items->filter(fn (OrderItem $item) => $inClub($item->club_id))->values()
                    );

                    return $order;
                })
                ->filter(fn (Order $order) => $order->items->isNotEmpty())
                ->values();

            $payments = $payments->filter(fn (Payment $payment) => $inClub($payment->club_id))->values();

            $cancellations = $cancellations->filter(fn (OrderItemCancellation $c) => $inClub($c->orderItem?->club_id))->values();
        }

        $devices = $this->deviceBreakdown($orders, $payments);

        if ($device === '') {
            $summary = $this->summary($orders, $payments, $cancellations, itemBased: $club !== null);

            if ($club) {
                $summary['paid_amount'] = (float) ($settlement['clubs'][0]['revenue'] ?? 0);
            }

            return [
                'summary' => $summary,
                'openOrders' => $this->openOrders($orders),
                'payments' => $payments,
                'devices' => $devices,
                'deviceLabel' => null,
                'clubs' => $settlement,
                'clubLabel' => $club?->name,
                'helpers' => FestivalFigures::helpers($payments),
                'discounts' => FestivalFigures::discounts($orders->flatMap(fn (Order $order) => $order->items)),
                'tips' => FestivalFigures::tips($payments),
                'promotions' => FestivalFigures::promotions($orders->flatMap(fn (Order $order) => $order->items)),
                'taxes' => FestivalFigures::taxes($orders->flatMap(fn (Order $order) => $order->items)),
            ];
        }

        $deviceId = $device === self::NO_DEVICE ? null : (int) $device;

        $matches = fn (?int $id): bool => $deviceId === null
            ? $id === null
            : $id === $deviceId;

        /*
         * Nur Bestellungen mit vom Gerät bonierten Positionen, und an
         * diesen nur die eigenen Positionen.
         */
        $filteredOrders = $orders
            ->map(function (Order $order) use ($matches): Order {
                $order->setRelation(
                    'items',
                    $order->items->filter(fn (OrderItem $item) => $matches($item->device_id))->values()
                );

                return $order;
            })
            ->filter(fn (Order $order) => $order->items->isNotEmpty())
            ->values();

        $filteredPayments = $payments
            ->filter(fn (Payment $payment) => $matches($payment->device_id))
            ->values();

        $filteredCancellations = $cancellations
            ->filter(fn (OrderItemCancellation $c) => $matches($c->orderItem?->device_id))
            ->values();

        return [
            'summary' => $this->summary(
                $filteredOrders,
                $filteredPayments,
                $filteredCancellations,
                itemBased: true,
            ),
            'openOrders' => $this->openOrders($filteredOrders),
            'payments' => $filteredPayments,
            'devices' => $devices,
            'deviceLabel' => $deviceId === null
                ? 'Ohne Gerät'
                : (Device::withTrashed()->whereKey($deviceId)->value('name') ?? 'Gerät #'.$deviceId),
            'clubs' => $settlement,
            'clubLabel' => $club?->name,
            'helpers' => FestivalFigures::helpers($filteredPayments),
            'discounts' => FestivalFigures::discounts($filteredOrders->flatMap(fn (Order $order) => $order->items)),
            'tips' => FestivalFigures::tips($filteredPayments),
            'promotions' => FestivalFigures::promotions($filteredOrders->flatMap(fn (Order $order) => $order->items)),
            'taxes' => FestivalFigures::taxes($filteredOrders->flatMap(fn (Order $order) => $order->items)),
        ];
    }

    /**
     * @param Collection<int, Order> $orders
     * @param Collection<int, Payment> $payments
     * @param Collection<int, OrderItemCancellation> $cancellations
     * @param bool $itemBased beim Gerätefilter Bons und offenen Betrag
     *        aus den eigenen Positionen rechnen, da Zahlungen eines
     *        Tisches von anderen Geräten kassiert worden sein können.
     * @return array<string, int|float>
     */
    private function summary(
        Collection $orders,
        Collection $payments,
        Collection $cancellations,
        bool $itemBased = false,
    ): array {
        $allItems = $orders->flatMap(fn (Order $order) => $order->items);

        // Pfand ist kein Umsatz und wird eigens ausgewiesen
        $items = $allItems->reject(fn (OrderItem $item) => $item->is_deposit);

        $deposits = FestivalFigures::deposits($payments);

        $grossAmount = $items->sum(
            fn (OrderItem $item) => (float) $item->price * (int) $item->quantity
        );

        $payableAmount = $items->sum(
            fn (OrderItem $item) => (float) $item->price * $this->openQuantity($item)
        );

        $cancelledAmount = $cancellations->sum(
            fn (OrderItemCancellation $cancellation) =>
                (float) ($cancellation->orderItem?->price ?? 0) * (int) $cancellation->quantity
        );

        /*
         * Eingelöste Bons sind bereits an der stationären Kassa als
         * Umsatz verbucht und dürfen hier nicht doppelt zählen.
         */
        $voucherOrderAmount = $itemBased
            ? (float) $items
                ->filter(fn (OrderItem $item) => $item->payment?->payment_method === Payment::VOUCHER)
                ->sum(fn (OrderItem $item) => (float) $item->price * $this->openQuantity($item))
            : (float) $orders->sum(
                fn (Order $order) => $order->payments
                    ->where('payment_method', Payment::VOUCHER)
                    ->sum('amount')
            );

        $voucherAmount = (float) $payments
            ->where('payment_method', Payment::VOUCHER)
            ->sum('amount');

        $grossAmount -= $voucherOrderAmount;
        $payableAmount -= $voucherOrderAmount;

        $paidAmount = (float) $payments->sum('amount') - $voucherAmount - $deposits['deposit_balance'];

        $openAmount = $itemBased
            ? $items
                ->whereNull('paid_at')
                ->sum(fn (OrderItem $item) => (float) $item->price * $this->openQuantity($item))
            : $payableAmount - $paidAmount;

        return [
            'orders_total' => $orders->count(),
            'orders_open' => $orders->where('status', Order::STATUS_OPEN)->count(),
            'orders_paid' => $orders->where('status', Order::STATUS_PAID)->count(),
            'orders_cancelled' => $orders->where('status', Order::STATUS_CANCELLED)->count(),
            'gross_amount' => round($grossAmount, 2),
            'cancelled_amount' => round($cancelledAmount, 2),
            'payable_amount' => round($payableAmount, 2),
            'paid_amount' => round($paidAmount, 2),
            'cash_amount' => round((float) $payments->where('payment_method', Payment::CASH)->sum('amount'), 2),
            'card_amount' => round((float) $payments->where('payment_method', Payment::CARD)->sum('amount'), 2),
            'voucher_amount' => round($voucherAmount, 2),
            'helper_amount' => round((float) $payments->where('payment_method', Payment::HELPER)->sum('amount'), 2),
            'discount_amount' => round($items->sum(fn (OrderItem $item) => $item->discount_amount), 2),
            ...$deposits,
            'tip_amount' => round((float) $payments->sum('tip_amount'), 2),
            'promotion_savings' => round(collect(FestivalFigures::promotions($items))->sum('savings'), 2),
            'open_amount' => max(0, round($openAmount, 2)),
            'payments_count' => $payments->count(),
            'cancellations_count' => $cancellations->count(),
            'cancelled_quantity' => (int) $cancellations->sum('quantity'),
        ];
    }

    /**
     * Ein Eintrag pro Gerät, das an diesem Tag boniert oder kassiert hat.
     *
     * @param Collection<int, Order> $orders
     * @param Collection<int, Payment> $payments
     * @return Collection<int, array<string, mixed>>
     */
    private function deviceBreakdown(Collection $orders, Collection $payments): Collection
    {
        $items = $orders->flatMap(fn (Order $order) => $order->items);

        $keys = $items->pluck('device_id')
            ->merge($payments->pluck('device_id'))
            ->map(fn ($id) => $id === null ? self::NO_DEVICE : (string) $id)
            ->unique();

        $names = Device::withTrashed()
            ->whereKey($keys->reject(self::NO_DEVICE)->all())
            ->pluck('name', 'id');

        return $keys
            ->map(function (string $key) use ($items, $payments, $names): array {
                $deviceId = $key === self::NO_DEVICE ? null : (int) $key;

                $deviceItems = $items->filter(fn (OrderItem $item) => $item->device_id === $deviceId);
                $devicePayments = $payments->filter(fn (Payment $payment) => $payment->device_id === $deviceId);

                $voucher = (float) $devicePayments->where('payment_method', Payment::VOUCHER)->sum('amount');

                return [
                    'key' => $key,
                    'name' => $deviceId === null
                        ? 'Ohne Gerät'
                        : ($names[$deviceId] ?? 'Gerät #'.$deviceId),
                    'booked_amount' => round($deviceItems
                        ->reject(fn (OrderItem $item) => $item->is_deposit || $item->payment?->payment_method === Payment::VOUCHER)
                        ->sum(fn (OrderItem $item) => (float) $item->price * $this->openQuantity($item)), 2),
                    'paid_amount' => round((float) $devicePayments->sum('amount') - $voucher - FestivalFigures::deposits($devicePayments)['deposit_balance'], 2),
                    'cash_amount' => round((float) $devicePayments->where('payment_method', Payment::CASH)->sum('amount'), 2),
                    'card_amount' => round((float) $devicePayments->where('payment_method', Payment::CARD)->sum('amount'), 2),
                    'voucher_amount' => round($voucher, 2),
                    'payments_count' => $devicePayments->count(),
                ];
            })
            ->sortBy([
                fn (array $a, array $b) => ($a['key'] === self::NO_DEVICE) <=> ($b['key'] === self::NO_DEVICE),
                fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']),
            ])
            ->values();
    }

    /**
     * @param Collection<int, Order> $orders
     * @return Collection<int, Order>
     */
    private function openOrders(Collection $orders): Collection
    {
        return $orders
            ->where('status', Order::STATUS_OPEN)
            ->sortByDesc('created_at')
            ->values();
    }

    private function openQuantity(OrderItem $item): int
    {
        return max(0, (int) $item->quantity - (int) $item->cancelled_quantity);
    }
}
