<?php

namespace App\Services;

use App\Events\PickupBoardChanged;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PickupTicket;
use App\Models\PrintJob;
use App\Models\Setting;
use App\Models\Table;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Abholnummern: vergeben beim Bonieren (Tisch/Kasse mit Schalter
 * „Abholnummer“), abholbereit sobald die Küche alle zugehörigen Bons
 * fertig gemeldet hat oder die Ausgabe „Fertig“ tippt, danach
 * abgeholt (Antippen oder automatisch nach der eingestellten Zeit).
 */
class PickupService
{
    private static bool $changePending = false;

    /**
     * Neue Abholnummer für die gerade bonierten Positionen.
     *
     * @param  array<int, OrderItem>  $items
     */
    public function issue(Order $order, Table $table, array $items): ?PickupTicket
    {
        // Trainingsbestellungen verbrauchen keine echten Abholnummern
        if (! $table->pickup_numbers || $order->is_training) {
            return null;
        }

        // Nur Pfand (z. B. Becherrückgabe) braucht keine Nummer
        $items = array_values(array_filter($items, fn (OrderItem $item) => ! $item->is_deposit));

        if ($items === []) {
            return null;
        }

        $ticket = $this->createWithNextNumber($order, $table);

        OrderItem::query()
            ->whereIn('id', array_map(fn (OrderItem $item) => $item->id, $items))
            ->update(['pickup_ticket_id' => $ticket->id]);

        foreach ($items as $item) {
            $item->pickup_ticket_id = $ticket->id;
            $item->setRelation('pickupTicket', $ticket);
        }

        $this->changed();

        return $ticket;
    }

    /**
     * Fortlaufende Nummer je Tag. Zwei Kassen gleichzeitig: die
     * eindeutige Nummer pro Tag verhindert Doppelte, dann neu zählen.
     */
    private function createWithNextNumber(Order $order, Table $table): PickupTicket
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($order, $table): PickupTicket {
                    $next = (int) PickupTicket::query()->whereDate('business_date', today())->max('number') + 1;

                    return PickupTicket::create([
                        'business_date' => today()->toDateString(),
                        'number' => $next,
                        'order_id' => $order->id,
                        'table_id' => $table->id,
                        'status' => PickupTicket::STATUS_PREPARING,
                    ]);
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 5) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Nach „fertig“ in der Küche: Nummern dieser Bestellung prüfen.
     */
    public function syncOrder(?int $orderId): void
    {
        if (! $orderId) {
            return;
        }

        PickupTicket::query()
            ->where('order_id', $orderId)
            ->where('status', PickupTicket::STATUS_PREPARING)
            ->get()
            ->each(fn (PickupTicket $ticket) => $this->refreshReady($ticket));
    }

    /**
     * Abholbereit, wenn es Küchenbons für die Nummer gibt und alle
     * fertig sind. Ohne Küchenbon (z. B. Stationärkasse, sofort
     * gedruckte Bons) meldet die Ausgabe „Fertig“ von Hand.
     */
    public function refreshReady(PickupTicket $ticket): bool
    {
        if ($ticket->status !== PickupTicket::STATUS_PREPARING) {
            return false;
        }

        $itemIds = $ticket->items()->pluck('id')->map(fn ($id) => (int) $id);

        $jobs = PrintJob::query()
            ->where('order_id', $ticket->order_id)
            ->where('type', PrintJob::TYPE_PRODUCTION)
            ->where('show_on_monitor', true)
            ->get()
            ->filter(fn (PrintJob $job) => collect($job->payload['items'] ?? [])
                ->pluck('order_item_id')
                ->map(fn ($id) => (int) $id)
                ->intersect($itemIds)
                ->isNotEmpty());

        if ($jobs->isEmpty() || $jobs->contains(fn (PrintJob $job) => $job->production_completed_at === null)) {
            return false;
        }

        $this->markReady($ticket);

        return true;
    }

    public function markReady(PickupTicket $ticket): void
    {
        $ticket->update([
            'status' => PickupTicket::STATUS_READY,
            'ready_at' => now(),
            'collected_at' => null,
        ]);

        $this->changed();
    }

    public function markCollected(PickupTicket $ticket): void
    {
        $ticket->update([
            'status' => PickupTicket::STATUS_COLLECTED,
            'ready_at' => $ticket->ready_at ?? now(),
            'collected_at' => now(),
        ]);

        $this->changed();
    }

    /**
     * Versehentlich getippt: abgeholt → abholbereit, abholbereit → in Arbeit.
     */
    public function undo(PickupTicket $ticket): void
    {
        $ticket->update(match ($ticket->status) {
            PickupTicket::STATUS_COLLECTED => ['status' => PickupTicket::STATUS_READY, 'ready_at' => now(), 'collected_at' => null],
            default => ['status' => PickupTicket::STATUS_PREPARING, 'ready_at' => null, 'collected_at' => null],
        });

        $this->changed();
    }

    /**
     * Vergessene Nummern nach der eingestellten Zeit ausblenden.
     */
    public function expire(): int
    {
        $minutes = Setting::pickupReadyMinutes();

        if ($minutes <= 0) {
            return 0;
        }

        $expired = PickupTicket::query()
            ->where('status', PickupTicket::STATUS_READY)
            ->where('ready_at', '<', now()->subMinutes($minutes))
            ->update(['status' => PickupTicket::STATUS_COLLECTED, 'collected_at' => now()]);

        if ($expired > 0) {
            $this->changed();
        }

        return $expired;
    }

    /**
     * Offene Nummern von heute (in Arbeit und abholbereit), optional
     * nur mit Positionen eines Arbeitsplatzes. Vollständig stornierte
     * Nummern verschwinden.
     *
     * @return array{preparing: Collection<int, PickupTicket>, ready: Collection<int, PickupTicket>}
     */
    public function board(?int $stationId = null): array
    {
        $this->expire();

        $tickets = PickupTicket::query()
            ->today()
            ->whereIn('status', [PickupTicket::STATUS_PREPARING, PickupTicket::STATUS_READY])
            ->with(['items.product.category', 'table'])
            ->orderBy('number')
            ->get()
            ->filter(fn (PickupTicket $ticket) => $ticket->items->sum(fn (OrderItem $item) => $item->open_quantity) > 0)
            ->when($stationId !== null, fn (Collection $tickets) => $tickets->filter(
                fn (PickupTicket $ticket) => $ticket->items->contains(
                    fn (OrderItem $item) => (int) $item->product?->category?->production_station_id === $stationId
                )
            ))
            ->values();

        return [
            'preparing' => $tickets->where('status', PickupTicket::STATUS_PREPARING)->values(),
            'ready' => $tickets->where('status', PickupTicket::STATUS_READY)->sortByDesc('ready_at')->values(),
        ];
    }

    /**
     * Zuletzt abgeholte Nummern (zum Rückgängigmachen an der Ausgabe).
     *
     * @return Collection<int, PickupTicket>
     */
    public function recentlyCollected(int $limit = 8): Collection
    {
        return PickupTicket::query()
            ->today()
            ->where('status', PickupTicket::STATUS_COLLECTED)
            ->orderByDesc('collected_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Abholnummern der Positionen einer Zahlung (für den Beleg).
     *
     * @param  iterable<int>  $orderItemIds
     * @return list<int>
     */
    public static function numbersForItems(iterable $orderItemIds): array
    {
        $ids = collect($orderItemIds)->filter()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return PickupTicket::query()
            ->whereIn('id', OrderItem::query()->whereIn('id', $ids)->whereNotNull('pickup_ticket_id')->select('pickup_ticket_id'))
            ->orderBy('number')
            ->pluck('number')
            ->map(fn ($number) => (int) $number)
            ->all();
    }

    /**
     * Ein Live-Signal je Transaktion, erst nach dem Commit.
     */
    public function changed(): void
    {
        if (self::$changePending) {
            return;
        }

        self::$changePending = true;

        DB::afterCommit(function (): void {
            self::$changePending = false;

            try {
                PickupBoardChanged::dispatch();
            } catch (\Throwable $e) {
                Log::warning('Abholanzeige-Broadcast fehlgeschlagen: '.$e->getMessage());
            }
        });
    }
}
