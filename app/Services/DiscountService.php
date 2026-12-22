<?php

namespace App\Services;

use App\Exceptions\PaymentRejectedException;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Table;
use Illuminate\Support\Facades\DB;

/**
 * Rabatt in Prozent auf ausgewählte, noch offene Mengen. Teilmengen
 * werden wie bei der Teilzahlung als eigene Position abgespalten; der
 * Originalpreis bleibt in list_price erhalten. 100 % = Freigetränk:
 * die Position ist damit erledigt.
 */
class DiscountService
{
    public function __construct(
        private readonly DailyClosingService $dailyClosingService,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    /**
     * @param  array<int|string, int>  $selection  OrderItem-ID => Menge
     * @return float gewährter Rabatt in €
     */
    public function apply(
        Order $order,
        array $selection,
        int $percent,
        string $reason,
        ?int $deviceId = null,
        ?int $userId = null,
    ): float {
        $reason = trim($reason);

        if ($percent < 1 || $percent > 100) {
            throw new PaymentRejectedException('Der Rabatt muss zwischen 1 und 100 % liegen.');
        }

        if (mb_strlen($reason) < 3) {
            throw new PaymentRejectedException('Bitte eine Begründung für den Rabatt angeben.');
        }

        $this->dailyClosingService->assertOpen(today());

        return DB::transaction(function () use ($order, $selection, $percent, $reason, $deviceId, $userId): float {
            Table::lockForBooking($order->table_id);

            $discount = 0.0;
            $lines = [];

            foreach ($selection as $itemId => $quantity) {
                $item = OrderItem::query()
                    ->with('product')
                    ->where('order_id', $order->id)
                    ->whereNull('paid_at')
                    ->lockForUpdate()
                    ->find($itemId);

                if (! $item) {
                    continue;
                }

                if ($item->is_deposit) {
                    throw new PaymentRejectedException('Auf Pfand gibt es keinen Rabatt.');
                }

                if ($item->list_price !== null) {
                    throw new PaymentRejectedException(
                        ($item->product?->name ?? 'Diese Position').' ist bereits rabattiert.'
                    );
                }

                $openQuantity = $item->open_quantity;
                $discountQuantity = min(max(0, (int) $quantity), $openQuantity);

                if ($discountQuantity <= 0 || (float) $item->price <= 0) {
                    continue;
                }

                $listPrice = (float) $item->price;
                $newPrice = round($listPrice * (100 - $percent) / 100, 2);

                $attributes = [
                    'price' => $newPrice,
                    'list_price' => $listPrice,
                    'discount_percent' => $percent,
                    'discount_reason' => mb_substr($reason, 0, 255),
                    'discounted_by_device_id' => $deviceId,
                    'discounted_by_user_id' => $userId,
                    'discounted_at' => now(),
                    // Freigetränk: nichts mehr zu bezahlen
                    'paid_at' => $newPrice <= 0 ? now() : null,
                ];

                if ($discountQuantity >= $openQuantity) {
                    $item->update($attributes);
                } else {
                    OrderItem::create([
                        'order_id' => $item->order_id,
                        'product_id' => $item->product_id,
                        'club_id' => $item->club_id,
                        'is_deposit' => false,
                        'regular_price' => $item->regular_price,
                        'price_promotion_id' => $item->price_promotion_id,
                        'promotion_name' => $item->promotion_name,
                        'tax_rate' => $item->tax_rate,
                        'quantity' => $discountQuantity,
                        'note' => $item->note,
                        'status' => $item->status,
                        'device_id' => $item->device_id,
                        'user_id' => $item->user_id,
                        'cancelled_quantity' => 0,
                        // Nur Preisaufteilung: kein neuer Produktionsbon
                        'production_status' => $item->production_status,
                        'production_completed_quantity' => min($discountQuantity, (int) $item->production_completed_quantity),
                        'production_printed_quantity' => min($discountQuantity, (int) $item->production_printed_quantity),
                        ...$attributes,
                    ]);

                    $item->update(['quantity' => (int) $item->quantity - $discountQuantity]);
                }

                $amount = round(($listPrice - $newPrice) * $discountQuantity, 2);
                $discount += $amount;

                $lines[] = [
                    'product_id' => $item->product_id,
                    'name' => $item->product?->name,
                    'quantity' => $discountQuantity,
                    'list_price' => $listPrice,
                    'price' => $newPrice,
                ];
            }

            if ($lines === []) {
                throw new PaymentRejectedException('Bitte mindestens eine Position auswählen.');
            }

            $order->refresh()->recalculateTotal();
            $order->closeIfSettled();

            $this->activityLogger->log(
                ActivityLog::DISCOUNT_GRANTED,
                sprintf(
                    'Tisch %s: %d %% Rabatt (%s €) – %s',
                    $order->table?->number ?? '–',
                    $percent,
                    number_format($discount, 2, ',', '.'),
                    $reason
                ),
                $order,
                [
                    'percent' => $percent,
                    'reason' => $reason,
                    'amount' => round($discount, 2),
                    'items' => $lines,
                ],
                $userId,
            );

            return round($discount, 2);
        });
    }
}
