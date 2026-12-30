<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCancellation;
use App\Models\Payment;
use App\Support\FestivalFigures;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DailyClosingService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly StockService $stockService,
        private readonly ClubSettlement $clubSettlement,
        private readonly CashCountService $cashCountService,
    ) {
    }

    public function close(
        Carbon $businessDate,
        ?int $userId = null,
        ?Club $onlyClub = null
    ): DailyClosing {
        $businessDate = $businessDate
            ->copy()
            ->startOfDay();

        if ($businessDate->isFuture()) {
            throw new RuntimeException(
                'Ein zukünftiger Geschäftstag kann nicht abgeschlossen werden.'
            );
        }

        return DB::transaction(function () use (
            $businessDate,
            $userId,
            $onlyClub
        ): DailyClosing {
            /*
             * Parallele oder doppelte Abschlüsse verhindern.
             */
            $existingClosing = DailyClosing::query()
                ->whereDate('business_date', $businessDate)
                ->lockForUpdate()
                ->first();

            if ($existingClosing) {
                throw new RuntimeException(
                    'Dieser Geschäftstag wurde bereits abgeschlossen.'
                );
            }

            $orders = Order::query()->live()
                ->with([
                    'items.product',
                    'items.device',
                    'items.user',
                    'payments',
                    'table',
                ])
                ->whereDate('created_at', $businessDate)
                ->lockForUpdate()
                ->get();

            /*
             * Offene Bestellungen verhindern einen Abschluss.
             */
            $openOrders = $orders->filter(
                fn (Order $order): bool =>
                    $order->status === Order::STATUS_OPEN
            );

            if ($openOrders->isNotEmpty()) {
                $orderNumbers = $openOrders
                    ->pluck('id')
                    ->implode(', ');

                throw new RuntimeException(
                    'Der Tagesabschluss ist nicht möglich. '
                    .'Folgende Bestellungen sind noch offen: '
                    .$orderNumbers
                );
            }

            $payments = Payment::query()->live()
                ->with(['order.table', 'order.items', 'items', 'helper', 'device', 'user'])
                ->whereDate('created_at', $businessDate)
                ->lockForUpdate()
                ->get();

            $cancellations = OrderItemCancellation::query()->whereHas('orderItem', fn ($q) => $q->live())
                ->with([
                    'orderItem.product',
                    'orderItem.order.table',
                    'cancelledByUser',
                ])
                ->whereDate('cancelled_at', $businessDate)
                ->lockForUpdate()
                ->get();

            // Vereins-Benutzer: nur ein Tag, der allein ihrem Verein gehört
            if ($onlyClub && ($reason = $this->clubCloseBlocker($businessDate, $onlyClub))) {
                throw new RuntimeException($reason);
            }

            $grossAmount = $orders->sum(
                fn (Order $order): float =>
                $order->items->reject(fn ($item) => $item->is_deposit)->sum(
                    fn ($item): float =>
                        (float) $item->price
                        * (int) $item->quantity
                )
            );

            $payableAmount = $orders->sum(
                fn (Order $order): float =>
                $order->items->reject(fn ($item) => $item->is_deposit)->sum(
                    fn ($item): float =>
                        (float) $item->price
                        * max(
                            0,
                            (int) $item->quantity
                            - (int) $item->cancelled_quantity
                        )
                )
            );

            $cancelledAmount = $cancellations->sum(
                fn (OrderItemCancellation $cancellation): float =>
                    (float) (
                        $cancellation->orderItem?->price
                        ?? 0
                    )
                    * (int) $cancellation->quantity
            );

            /*
             * Eingelöste Bons sind bereits an der stationären Kassa als
             * Umsatz verbucht und dürfen hier nicht doppelt zählen.
             */
            $voucherOrderAmount = (float) $orders->sum(
                fn (Order $order): float => (float) $order->payments
                    ->where('payment_method', Payment::VOUCHER)
                    ->sum('amount')
            );

            $voucherAmount = (float) $payments
                ->where('payment_method', Payment::VOUCHER)
                ->sum('amount');

            $grossAmount -= $voucherOrderAmount;
            $payableAmount -= $voucherOrderAmount;

            /*
             * Pfand ist kein Umsatz: nur getrennt ausgewiesen. Die
             * Bar-Summe bleibt das echte Bargeld (inkl. Pfand).
             */
            $deposits = FestivalFigures::deposits($payments);

            $paidAmount = (float) $payments->sum('amount') - $voucherAmount - $deposits['deposit_balance'];

            $helperAmount = (float) $payments->where('payment_method', Payment::HELPER)->sum('amount');

            $discounts = FestivalFigures::discounts($orders->flatMap(fn (Order $order) => $order->items));
            $promotions = FestivalFigures::promotions($orders->flatMap(fn (Order $order) => $order->items));

            $cashCounts = $this->cashCountService->snapshot($businessDate);

            $cashAmount = (float) $payments
                ->where('payment_method', 'cash')
                ->sum('amount');

            $cardAmount = (float) $payments
                ->where('payment_method', 'card')
                ->sum('amount');

            $snapshot = [
                'version' => 2,

                'business_date' =>
                    $businessDate->format('Y-m-d'),

                'closed_at' => now()->toIso8601String(),

                'summary' => [
                    'orders_total' => $orders->count(),

                    'orders_paid' => $orders
                        ->where('status', Order::STATUS_PAID)
                        ->count(),

                    'orders_cancelled' => $orders
                        ->where(
                            'status',
                            Order::STATUS_CANCELLED
                        )
                        ->count(),

                    'gross_amount' => round(
                        $grossAmount,
                        2
                    ),

                    'cancelled_amount' => round(
                        $cancelledAmount,
                        2
                    ),

                    'payable_amount' => round(
                        $payableAmount,
                        2
                    ),

                    'paid_amount' => round(
                        $paidAmount,
                        2
                    ),

                    'cash_amount' => round(
                        $cashAmount,
                        2
                    ),

                    'card_amount' => round(
                        $cardAmount,
                        2
                    ),

                    'voucher_amount' => round(
                        $voucherAmount,
                        2
                    ),

                    'helper_amount' => round($helperAmount, 2),

                    'discount_amount' => round(collect($discounts)->sum('amount'), 2),

                    ...$deposits,

                    'tip_amount' => round((float) $payments->sum('tip_amount'), 2),

                    'promotion_savings' => round(collect($promotions)->sum('savings'), 2),

                    'cash_difference' => round(collect($cashCounts)->sum('difference'), 2),

                    'payments_count' => $payments->count(),

                    'cancellations_count' =>
                        $cancellations->count(),

                    'cancelled_quantity' =>
                        (int) $cancellations->sum('quantity'),
                ],

                /*
                 * Die Snapshot-Datensätze bleiben auch dann erhalten,
                 * wenn sich spätere Relationen oder Produktnamen ändern.
                 */
                'orders' => $orders
                    ->map(function (Order $order): array {
                        return [
                            'id' => $order->id,
                            'table_id' => $order->table_id,
                            'table_number' =>
                                $order->table?->number,
                            'status' => $order->status,
                            'total' => (float) $order->total,
                            'created_at' =>
                                $order->created_at?->toIso8601String(),

                            'items' => $order->items
                                ->map(fn ($item): array => [
                                    'id' => $item->id,
                                    'product_id' => $item->product_id,
                                    'product_name' =>
                                        $item->product?->name,
                                    'club_id' =>
                                        Club::resolveId($item->club_id),
                                    'quantity' =>
                                        (int) $item->quantity,
                                    'cancelled_quantity' =>
                                        (int) $item->cancelled_quantity,
                                    'price' =>
                                        (float) $item->price,
                                    'is_deposit' => (bool) $item->is_deposit,
                                    'list_price' => $item->list_price !== null ? (float) $item->list_price : null,
                                    'regular_price' => $item->regular_price !== null ? (float) $item->regular_price : null,
                                    'promotion_name' => $item->promotion_name,
                                    'note' => $item->note,
                                    'paid_at' =>
                                        $item->paid_at?->toIso8601String(),
                                    'payment_id' =>
                                        $item->payment_id,
                                ])
                                ->values()
                                ->all(),
                        ];
                    })
                    ->values()
                    ->all(),

                'payments' => $payments
                    ->map(fn (Payment $payment): array => [
                        'id' => $payment->id,
                        'order_id' => $payment->order_id,
                        'table_number' =>
                            $payment->order?->table?->number,
                        'payment_method' =>
                            $payment->payment_method,
                        'club_id' =>
                            Club::resolveId($payment->club_id),
                        'amount' =>
                            (float) $payment->amount,
                        'helper_id' => $payment->helper_id,
                        'helper_name' => $payment->helper?->name,
                        'tip_amount' => (float) $payment->tip_amount,
                        'created_at' =>
                            $payment->created_at?->toIso8601String(),
                    ])
                    ->values()
                    ->all(),

                /*
                 * Abrechnung je Verein und Verrechnung zwischen den
                 * Vereinen (bei nur einem Verein ein Eintrag).
                 */
                'clubs' => $this->clubSettlement->build($payments),

                // Festbetrieb
                'helpers' => FestivalFigures::helpers($payments),

                'discounts' => $discounts,

                'tips' => FestivalFigures::tips($payments),

                'promotions' => $promotions,

                // Umsatz je Steuersatz (Vereine mit Umsatzsteuer)
                'taxes' => FestivalFigures::taxes($orders->flatMap(fn (Order $order) => $order->items)),

                'cash_counts' => $cashCounts,

                'cancellations' => $cancellations
                    ->map(
                        function (
                            OrderItemCancellation $cancellation
                        ): array {
                            $item = $cancellation->orderItem;

                            return [
                                'id' => $cancellation->id,
                                'order_id' => $item?->order_id,
                                'order_item_id' =>
                                    $cancellation->order_item_id,
                                'table_number' =>
                                    $item?->order?->table?->number,
                                'product_name' =>
                                    $item?->product?->name,
                                'club_id' =>
                                    Club::resolveId($item?->club_id),
                                'quantity' =>
                                    (int) $cancellation->quantity,
                                'price' =>
                                    (float) ($item?->price ?? 0),
                                'reason' =>
                                    $cancellation->reason,
                                'cancelled_by' =>
                                    $cancellation->cancelled_by,
                                'cancelled_at' =>
                                    $cancellation
                                        ->cancelled_at
                                        ?->toIso8601String(),
                            ];
                        }
                    )
                    ->values()
                    ->all(),
            ];

            $closing = DailyClosing::create([
                'business_date' =>
                    $businessDate->format('Y-m-d'),

                'closed_at' => now(),
                'closed_by' => $userId,

                'orders_total' => $orders->count(),

                'orders_paid' => $orders
                    ->where('status', Order::STATUS_PAID)
                    ->count(),

                'orders_cancelled' => $orders
                    ->where(
                        'status',
                        Order::STATUS_CANCELLED
                    )
                    ->count(),

                'gross_amount' => round(
                    $grossAmount,
                    2
                ),

                'cancelled_amount' => round(
                    $cancelledAmount,
                    2
                ),

                'payable_amount' => round(
                    $payableAmount,
                    2
                ),

                'paid_amount' => round(
                    $paidAmount,
                    2
                ),

                'cash_amount' => round(
                    $cashAmount,
                    2
                ),

                'card_amount' => round(
                    $cardAmount,
                    2
                ),

                'payments_count' => $payments->count(),

                'cancellations_count' =>
                    $cancellations->count(),

                'cancelled_quantity' =>
                    (int) $cancellations->sum('quantity'),

                'snapshot' => $snapshot,
            ]);

            $this->activityLogger->log(
                ActivityLog::DAILY_CLOSING_CREATED,
                sprintf(
                    'Tagesabschluss %s: %s € bezahlt',
                    $businessDate->format('d.m.Y'),
                    number_format($paidAmount, 2, ',', '.')
                ),
                $closing,
                [
                    'business_date' => $businessDate->format('Y-m-d'),
                    'paid_amount' => round($paidAmount, 2),
                ],
                $userId,
            );

            /*
             * Von der Küche gesperrte Artikel sind am nächsten Tag
             * wieder bestellbar.
             */
            $this->stockService->unblockAll(
                $businessDate->copy()->endOfDay()
            );

            // Trainingsdaten werden mit dem Tagesabschluss gelöscht
            app(TrainingService::class)->purge();

            return $closing;
        });
    }

    /**
     * Warum dieser Verein den Tag nicht selbst abschließen darf, sonst
     * null. Der Abschluss gilt immer für den ganzen Tag und sperrt ihn,
     * deshalb darf kein anderer Verein beteiligt sein.
     */
    public function clubCloseBlocker(Carbon $date, Club $club): ?string
    {
        if ($date->isToday() && ! Club::single()?->is($club) && Club::isMulti()) {
            return 'Heute kassiert nicht nur '.$club->name.'. Den Tagesabschluss führt deshalb ein Benutzer ohne Vereinszuordnung durch.';
        }

        $items = OrderItem::query()->live()
            ->where(fn ($query) => $query
                ->whereHas('order', fn ($order) => $order->live()->whereDate('created_at', $date))
                ->orWhereHas('payment', fn ($payment) => $payment->live()->whereDate('created_at', $date))
                ->orWhereHas('cancellations', fn ($cancellation) => $cancellation->whereDate('cancelled_at', $date)))
            ->distinct()
            ->pluck('club_id');

        $payments = Payment::query()->live()
            ->whereDate('created_at', $date)
            ->distinct()
            ->pluck('club_id');

        $clubs = $items->concat($payments)->map(fn ($id) => Club::resolveId($id))->unique();

        if ($clubs->isEmpty()) {
            return 'An diesem Tag gibt es keine Umsätze.';
        }

        return $clubs->all() === [$club->id]
            ? null
            : 'An diesem Tag hatten mehrere Vereine Umsätze. Den Tagesabschluss führt deshalb ein Benutzer ohne Vereinszuordnung durch.';
    }

    public function findForDate(
        Carbon $businessDate
    ): ?DailyClosing {
        return DailyClosing::query()
            ->with('closedByUser')
            ->whereDate(
                'business_date',
                $businessDate
            )
            ->first();
    }

    public function isClosed(
        Carbon $businessDate
    ): bool {
        return DailyClosing::query()
            ->whereDate(
                'business_date',
                $businessDate
            )
            ->exists();
    }

    public function assertOpen(
        Carbon $businessDate
    ): void {
        if ($this->isClosed($businessDate)) {
            throw new RuntimeException(
                'Der Geschäftstag '
                .$businessDate->format('d.m.Y')
                .' wurde bereits abgeschlossen.'
            );
        }
    }
}
