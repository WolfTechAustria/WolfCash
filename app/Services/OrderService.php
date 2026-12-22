<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Table;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private readonly DailyClosingService $dailyClosingService,
        private readonly StockService $stockService,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function createOrder(
        int $tableId,
        array $cart,
        ?PrintService $printService = null,
        bool $forceNewOrder = false,
        string $source = Order::SOURCE_POS,
        ?\Closure $onOrderCreated = null,
        ?string $reservationHolder = null,
        ?int $deviceId = null,
        ?int $userId = null,
    ): Order {
        $this->dailyClosingService->assertOpen(
            today()
        );

        return DB::transaction(function () use (
            $tableId,
            $cart,
            $printService,
            $forceNewOrder,
            $source,
            $onOrderCreated,
            $reservationHolder,
            $deviceId,
            $userId
        ): Order {
            /*
             * Erst den Tisch sperren: Zwei Kellner am selben Tisch dürfen
             * keine zweite offene Bestellung anlegen und nicht in eine
             * Bestellung buchen, die gerade abkassiert wird.
             */
            $table = Table::lockForBooking($tableId);

            /*
             * Bestand endgültig abbuchen und Warenkorb-Reservierungen
             * auflösen. SelfOrders (forceNewOrder) sind bereits bezahlt,
             * dort wird bei Überbuchung nur geklemmt statt abgebrochen.
             */
            $this->stockService->consume(
                $cart,
                $reservationHolder,
                strict: ! $forceNewOrder,
            );

            $order = null;

            /*
             * Normale Kellnerbestellung:
             * bestehende offene Tisch-Order verwenden.
             *
             * SelfOrder:
             * immer eine neue eigenständige Order.
             */
            if (! $forceNewOrder) {
                $order = Order::query()
                    ->where(
                        'table_id',
                        $table->id
                    )
                    ->where(
                        'status',
                        Order::STATUS_OPEN
                    )
                    ->first();
            }

            if (! $order) {
                $order = Order::create([
                    'table_id' => $table->id,
                    'status' => Order::STATUS_OPEN,
                    'source' => $source,
                    'total' => 0,
                ]);
            }

            $createdItems = [];

            foreach ($cart as $item) {
                $quantity = (int) (
                    $item['quantity']
                    ?? 0
                );

                if ($quantity <= 0) {
                    continue;
                }

                $orderItem = OrderItem::create([
                    'order_id' =>
                        $order->id,

                    'product_id' =>
                        $item['id'],

                    'quantity' =>
                        $quantity,

                    'price' =>
                        $item['price'],

                    // Preisaktion (Snapshot wie der Preis)
                    'regular_price' => $item['regular_price'] ?? null,
                    'price_promotion_id' => $item['price_promotion_id'] ?? null,
                    'promotion_name' => $item['promotion_name'] ?? null,

                    // Steuersatz der Self-Order übernehmen, sonst aus dem Produkt
                    ...(array_key_exists('tax_rate', $item) ? ['tax_rate' => $item['tax_rate']] : []),

                    'note' =>
                        $item['note']
                        ?? null,

                    /*
                     * Bei normalen POS-Bestellungen nicht gesetzt.
                     *
                     * SelfOrder übergibt den bereits bestätigten
                     * Zahlungszeitpunkt.
                     */
                    'paid_at' =>
                        $item['paid_at']
                        ?? null,

                    'device_id' =>
                        $deviceId,

                    'user_id' =>
                        $userId,

                    'status' =>
                        OrderItem::STATUS_PENDING,

                    'production_status' =>
                        OrderItem::PRODUCTION_PENDING,

                    'production_completed_quantity' =>
                        0,

                    'production_printed_quantity' =>
                        0,
                ]);

                $createdItems[] =
                    $orderItem;
            }

            $order->recalculateTotal();

            if ($createdItems !== []) {
                $this->logBooking($table, $order, $createdItems, $source, $userId);
            }

            /*
             * SelfOrders sind schon bezahlt und werden gleich danach
             * abgeschlossen – sie belegen den Tisch nicht.
             */
            if (! $forceNewOrder) {
                $table->update([
                    'status' => 'occupied',
                ]);
            }

            // Abholnummer (Tisch/Kasse mit Schalter „Abholnummer“) vor den Bons,
            // damit sie auf Bon und Küchenmonitor steht
            $pickupTicket = $createdItems !== []
                ? app(PickupService::class)->issue($order, $table, $createdItems)
                : null;

            /*
             * Produktionsbon auch bei bereits bezahlten
             * SelfOrder-Positionen erzeugen.
             */
            if (
                $printService
                && $createdItems !== []
            ) {
                $printService
                    ->createProductionJobs(
                        $order,
                        $createdItems
                    );
            }

            /*
             * Alternativer Druckweg für Bestellquellen, die keinen
             * Produktionsbon an den Stationen wollen (z. B. stationäre
             * Selbstbedienungskassen), sondern ein eigenes Ticket.
             */
            if (
                $onOrderCreated
                && $createdItems !== []
            ) {
                $onOrderCreated($order, $createdItems);
            }

            // Abholnummer genau dieses Vorgangs (nur Relation, wird nicht gespeichert)
            return $order->fresh([
                'items.product',
                'table',
            ])->setRelation('issuedPickupTicket', $pickupTicket);
        });
    }

    /**
     * @param array<int, OrderItem> $items
     */
    private function logBooking(
        Table $table,
        Order $order,
        array $items,
        string $source,
        ?int $userId,
    ): void {
        $items = collect($items);

        $this->activityLogger->log(
            ActivityLog::ORDER_BOOKED,
            sprintf(
                'Tisch %s: %d Stück boniert, %s €',
                $table->number,
                $items->sum('quantity'),
                number_format(
                    $items->sum(fn (OrderItem $item) => (float) $item->price * $item->quantity),
                    2,
                    ',',
                    '.'
                )
            ),
            $order,
            [
                'source' => $source,
                'items' => $items
                    ->map(fn (OrderItem $item) => [
                        'product_id' => $item->product_id,
                        'quantity' => $item->quantity,
                        'price' => (float) $item->price,
                    ])
                    ->all(),
            ],
            $userId,
        );
    }
}
