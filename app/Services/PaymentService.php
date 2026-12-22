<?php

namespace App\Services;

use App\Exceptions\PaymentAmountMismatchException;
use App\Exceptions\PaymentRejectedException;
use App\Models\Helper;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Table;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(
        private readonly DailyClosingService $dailyClosingService,
        private readonly PaymentReceiptService $paymentReceiptService,
        private readonly StockService $stockService,
        private readonly ActivityLogger $activityLogger,
        private readonly HelperService $helperService,
    ) {
    }

    private function logPayment(Payment $payment, Order $order): void
    {
        $this->activityLogger->log(
            ActivityLog::PAYMENT_CREATED,
            sprintf(
                'Tisch %s: %s € %s',
                $order->table?->number ?? '–',
                number_format((float) $payment->amount, 2, ',', '.'),
                Payment::methodLabel($payment->payment_method)
            ),
            $payment,
            [
                'order_id' => $order->id,
                'amount' => (float) $payment->amount,
                'method' => $payment->payment_method,
            ],
        );
    }

    /**
     * Bezahlt ausgewählte Mengen und erzeugt dafür genau
     * einen Zahlungsdatensatz samt Kundenbeleg.
     *
     * @param array<int|string, int> $selectedForPayment
     * @param array{name: ?string, address: ?string, vat_id: ?string}|null $invoiceRecipient
     * @param float|null $expectedAmount Muss exakt verbucht werden, sonst Rollback
     */
    public function paySelection(
        Order $order,
        array $selectedForPayment,
        string $method,
        ?array $invoiceRecipient = null,
        ?float $expectedAmount = null,
        int|false|null $clubId = false,
        ?int $helperId = null
    ): ?Payment {
        $this->dailyClosingService->assertOpen(today());

        if ($order->is_training && $method === Payment::CARD) {
            throw new \RuntimeException('Im Trainingsmodus ist keine Kartenzahlung möglich.');
        }

        return DB::transaction(function () use (
            $order,
            $selectedForPayment,
            $method,
            $invoiceRecipient,
            $expectedAmount,
            $clubId,
            $helperId
        ): ?Payment {
            Table::lockForBooking($order->table_id);

            $amount = 0.0;
            $receiptItems = [];
            $paidItemIds = [];

            foreach ($selectedForPayment as $itemId => $quantity) {
                $item = OrderItem::query()
                    ->with('product')
                    ->where('order_id', $order->id)
                    ->whereNull('paid_at')
                    ->lockForUpdate()
                    ->find($itemId);

                if (! $item) {
                    continue;
                }

                $openQuantity = (int) $item->open_quantity;

                $payQuantity = min(
                    max(0, (int) $quantity),
                    $openQuantity
                );

                if ($payQuantity <= 0) {
                    continue;
                }

                $unitPrice = (float) $item->price;
                $lineTotal = round(
                    $unitPrice * $payQuantity,
                    2
                );

                $amount += $lineTotal;

                /*
                 * Snapshot für genau diese Zahlung.
                 * Dieser wird später nicht aus den veränderten
                 * OrderItems rekonstruiert.
                 */
                $receiptItems[] = [
                    'order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $item->product?->name
                        ?? 'Unbekanntes Produkt',
                    'quantity' => $payQuantity,
                    'unit_price' => round($unitPrice, 2),
                    'total' => $lineTotal,
                    'note' => $item->note,
                    'is_deposit' => (bool) $item->is_deposit,
                    'tax_rate' => \App\Support\TaxRate::normalize($item->tax_rate),
                ];

                /*
                 * Die gesamte noch offene Menge dieser Position
                 * wird bezahlt.
                 */
                if ($payQuantity >= $openQuantity) {
                    $item->update([
                        'paid_at' => now(),
                    ]);

                    $paidItemIds[] = $item->id;

                    continue;
                }

                /*
                 * Teilzahlung:
                 * Die bezahlte Menge wird als eigener, bereits
                 * bezahlter Datensatz abgespalten.
                 */
                $paidItemIds[] = OrderItem::create([
                    'order_id' => $item->order_id,
                    'product_id' => $item->product_id,
                    'club_id' => $item->club_id,
                    'quantity' => $payQuantity,
                    'price' => $item->price,
                    'is_deposit' => (bool) $item->is_deposit,

                    // Preisaktion und Rabatt gehören zur abgespaltenen Menge dazu
                    ...$item->only(OrderItem::PRICE_SNAPSHOT_FIELDS),

                    // Herkunft (bonierendes Gerät bzw. Benutzer) bleibt erhalten
                    'device_id' => $item->device_id,
                    'user_id' => $item->user_id,
                    'note' => $item->note,
                    'status' => $item->status,
                    'paid_at' => now(),
                    'cancelled_quantity' => 0,

                    /*
                     * Diese Position bildet nur die Zahlungsaufteilung
                     * ab und darf keinen neuen Produktionsbon auslösen.
                     */
                    'production_status' =>
                        $item->production_status,

                    'production_completed_quantity' => min(
                        $payQuantity,
                        (int) $item->production_completed_quantity
                    ),

                    'production_printed_quantity' => min(
                        $payQuantity,
                        (int) $item->production_printed_quantity
                    ),
                ])->id;

                /*
                 * Stornierte Mengen verbleiben am ursprünglichen
                 * Datensatz. Abgezogen wird nur die bezahlte Menge.
                 */
                $item->update([
                    'quantity' =>
                        (int) $item->quantity - $payQuantity,
                ]);
            }

            if (! $this->hasPayableItems($receiptItems)) {
                return null;
            }

            $helper = $this->guardPayment($method, round($amount, 2), $receiptItems, $helperId);

            /*
             * Kartenzahlungen sind bereits für einen festen Betrag
             * reserviert. Weicht der Betrag inzwischen ab, wird nichts
             * verbucht (Rollback) und die Reservierung storniert.
             */
            if (
                $expectedAmount !== null
                && abs(round($amount, 2) - round($expectedAmount, 2)) > 0.004
            ) {
                throw new PaymentAmountMismatchException(
                    round($expectedAmount, 2),
                    round($amount, 2)
                );
            }

            $payment = Payment::create([
                'order_id' => $order->id,
                'amount' => round($amount, 2),
                'payment_method' => $method,
                'device_id' => $device = EnsureFloorDevice::resolveDevice(request())?->id,
                'user_id' => auth()->id(),
                'helper_id' => $helper?->id,
                'club_id' => Payment::collectingClubId($clubId, $device),
                'invoice_recipient_name' => $invoiceRecipient['name'] ?? null,
                'invoice_recipient_address' => $invoiceRecipient['address'] ?? null,
                'invoice_recipient_vat_id' => $invoiceRecipient['vat_id'] ?? null,
            ]);

            $this->finalizePayment($payment, $paidItemIds, $receiptItems);

            $this->paymentReceiptService->createAndDispatch(
                payment: $payment,
                order: $order,
                items: $receiptItems,
            );

            $order->refresh()->closeIfSettled();

            $this->logPayment($payment, $order);

            return $payment;
        });
    }

    /**
     * Bezahlt sämtliche noch offenen Positionen und erstellt
     * einen Beleg mit genau diesen Positionen.
     *
     * @param array{name: ?string, address: ?string, vat_id: ?string}|null $invoiceRecipient
     * @param float|null $expectedAmount Muss exakt verbucht werden, sonst Rollback
     */
    public function payRemaining(
        Order $order,
        string $method,
        ?array $invoiceRecipient = null,
        ?float $expectedAmount = null,
        int|false|null $clubId = false,
        ?int $helperId = null
    ): ?Payment {
        $this->dailyClosingService->assertOpen(today());

        if ($order->is_training && $method === Payment::CARD) {
            throw new \RuntimeException('Im Trainingsmodus ist keine Kartenzahlung möglich.');
        }

        return DB::transaction(function () use (
            $order,
            $method,
            $invoiceRecipient,
            $expectedAmount,
            $clubId,
            $helperId
        ): ?Payment {
            Table::lockForBooking($order->table_id);

            $openItems = $order->items()
                ->with('product')
                ->whereNull('paid_at')
                ->lockForUpdate()
                ->get()
                ->filter(
                    fn (OrderItem $item): bool =>
                        (int) $item->open_quantity > 0
                );

            $receiptItems = [];
            $amount = 0.0;
            $paidItemIds = [];

            foreach ($openItems as $item) {
                $payQuantity = (int) $item->open_quantity;
                $unitPrice = (float) $item->price;

                $lineTotal = round(
                    $unitPrice * $payQuantity,
                    2
                );

                $amount += $lineTotal;

                $receiptItems[] = [
                    'order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $item->product?->name
                        ?? 'Unbekanntes Produkt',
                    'quantity' => $payQuantity,
                    'unit_price' => round($unitPrice, 2),
                    'total' => $lineTotal,
                    'note' => $item->note,
                    'is_deposit' => (bool) $item->is_deposit,
                    'tax_rate' => \App\Support\TaxRate::normalize($item->tax_rate),
                ];

                $item->update([
                    'paid_at' => now(),
                ]);

                $paidItemIds[] = $item->id;
            }

            if (! $this->hasPayableItems($receiptItems)) {
                return null;
            }

            $helper = $this->guardPayment($method, round($amount, 2), $receiptItems, $helperId);

            /*
             * Kartenzahlungen sind bereits für einen festen Betrag
             * reserviert. Weicht der Betrag inzwischen ab, wird nichts
             * verbucht (Rollback) und die Reservierung storniert.
             */
            if (
                $expectedAmount !== null
                && abs(round($amount, 2) - round($expectedAmount, 2)) > 0.004
            ) {
                throw new PaymentAmountMismatchException(
                    round($expectedAmount, 2),
                    round($amount, 2)
                );
            }

            $payment = Payment::create([
                'order_id' => $order->id,
                'amount' => round($amount, 2),
                'payment_method' => $method,
                'device_id' => $device = EnsureFloorDevice::resolveDevice(request())?->id,
                'user_id' => auth()->id(),
                'helper_id' => $helper?->id,
                'club_id' => Payment::collectingClubId($clubId, $device),
                'invoice_recipient_name' => $invoiceRecipient['name'] ?? null,
                'invoice_recipient_address' => $invoiceRecipient['address'] ?? null,
                'invoice_recipient_vat_id' => $invoiceRecipient['vat_id'] ?? null,
            ]);

            $this->finalizePayment($payment, $paidItemIds, $receiptItems);

            $this->paymentReceiptService->createAndDispatch(
                payment: $payment,
                order: $order,
                items: $receiptItems,
            );

            $order->refresh()->closeIfSettled();

            $this->logPayment($payment, $order);

            return $payment;
        });
    }

    /**
     * Mindestens eine Position mit Preis (Pfandrückgaben zählen mit,
     * auch wenn sich Pfand und Rückgabe auf 0 € aufheben).
     *
     * @param  list<array{unit_price: float}>  $receiptItems
     */
    private function hasPayableItems(array $receiptItems): bool
    {
        foreach ($receiptItems as $receiptItem) {
            if (abs((float) $receiptItem['unit_price']) > 0.004) {
                return true;
            }
        }

        return false;
    }

    /**
     * Regeln je Zahlungsart, geprüft in der Transaktion (nichts wird
     * verbucht, wenn sie verletzt sind):
     * - negativer Betrag (Pfand-Auszahlung) nur bar,
     * - Helfer: Kontingent des (gesperrten) Helfers.
     *
     * @param  list<array<string, mixed>>  $receiptItems
     */
    private function guardPayment(string $method, float $amount, array $receiptItems, ?int $helperId): ?Helper
    {
        if ($amount < 0 && $method !== Payment::CASH) {
            throw new PaymentRejectedException(
                'Pfand-Auszahlung nur bar möglich. Bitte „Bar“ wählen oder weitere Positionen dazunehmen.'
            );
        }

        if ($method !== Payment::HELPER) {
            return null;
        }

        $helper = $helperId
            ? Helper::query()->whereKey($helperId)->lockForUpdate()->first()
            : null;

        if (! $helper) {
            throw new PaymentRejectedException('Bitte einen Helfer auswählen.');
        }

        $this->helperService->assertCanBook($helper, $receiptItems, $amount);

        return $helper;
    }

    /**
     * @param  list<int>  $paidItemIds
     * @param  list<array{product_id: ?int, quantity: int}>  $receiptItems
     */
    private function finalizePayment(
        Payment $payment,
        array $paidItemIds,
        array $receiptItems
    ): void {
        OrderItem::query()
            ->whereKey($paidItemIds)
            ->update(['payment_id' => $payment->id]);

        /*
         * Ein eingelöster Bon wurde an der stationären Kassa bereits
         * verkauft und vom Bestand abgebucht; die erneute Abbuchung
         * durch die Tischbestellung wird hier ausgeglichen.
         */
        if ($payment->payment_method !== Payment::VOUCHER || $payment->is_training) {
            return;
        }

        // Nach Produkt-ID sortiert sperren, wie StockService::consume, sonst drohen Deadlocks.
        $quantities = [];

        foreach ($receiptItems as $receiptItem) {
            if ($receiptItem['product_id'] !== null) {
                $quantities[$receiptItem['product_id']] =
                    ($quantities[$receiptItem['product_id']] ?? 0) + (int) $receiptItem['quantity'];
            }
        }

        ksort($quantities);

        foreach ($quantities as $productId => $quantity) {
            $this->stockService->restock($productId, $quantity);
        }
    }
}
