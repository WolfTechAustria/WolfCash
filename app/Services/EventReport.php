<?php

namespace App\Services;

use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\Event;
use App\Models\Order;
use App\Support\ClosingSnapshot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Gesamtauswertung einer Veranstaltung aus den Tagesabschlüssen im
 * Zeitraum. Grundlage sind die unveränderlichen Snapshots; noch nicht
 * abgeschlossene Tage werden nur als offen gemeldet.
 */
class EventReport
{
    /** Summenfelder aus den Tages-Kennzahlen. */
    private const SUM_FIELDS = [
        'orders_total', 'orders_paid', 'orders_cancelled',
        'gross_amount', 'cancelled_amount', 'payable_amount', 'paid_amount',
        'cash_amount', 'card_amount', 'voucher_amount', 'helper_amount',
        'discount_amount', 'deposit_collected', 'deposit_returned', 'deposit_balance',
        'cash_difference', 'tip_amount', 'promotion_savings',
        'payments_count', 'cancellations_count', 'cancelled_quantity',
    ];

    /**
     * @return array{
     *     days: list<array{date: Carbon, status: string, closing_id: ?int, paid_amount: float, orders: int}>,
     *     summary: array<string, int|float>,
     *     closed_days: int,
     *     open_days: int,
     *     products: list<array{name: string, quantity: int, amount: float}>,
     *     settlement: array{clubs: list<array<string, mixed>>, transfers: list<array<string, mixed>>},
     *     show_clubs: bool,
     *     helpers: list<array<string, mixed>>,
     *     tips: list<array<string, mixed>>,
     *     promotions: list<array<string, mixed>>,
     *     taxes: list<array<string, mixed>>,
     *     discounts: list<array{reason: string, quantity: int, amount: float}>,
     *     cash_counts: list<array<string, mixed>>,
     *     club_filter: ?array{id: int, name: string},
     * }
     */
    public function build(Event $event, ?Club $club = null): array
    {
        $closings = DailyClosing::query()
            ->whereDate('business_date', '>=', $event->starts_on)
            ->whereDate('business_date', '<=', $event->ends_on)
            ->orderBy('business_date')
            ->get()
            ->keyBy(fn (DailyClosing $closing) => $closing->business_date->toDateString());

        $snapshots = $closings->map(fn (DailyClosing $closing) => $club
            ? ClosingSnapshot::forClub($closing->snapshot ?? [], $club)
            : ($closing->snapshot ?? []));

        // Tage ohne Abschluss: gab es Bestellungen (dann noch offen)?
        $ordersByDay = Order::query()->live()
            ->whereDate('created_at', '>=', $event->starts_on)
            ->whereDate('created_at', '<=', $event->ends_on)
            ->get(['created_at'])
            ->countBy(fn (Order $order) => $order->created_at->toDateString());

        $days = $event->days()->map(function (Carbon $day) use ($closings, $snapshots, $ordersByDay): array {
            $key = $day->toDateString();
            $closing = $closings->get($key);
            $summary = $snapshots->get($key)['summary'] ?? [];

            return [
                'date' => $day,
                'status' => $closing ? 'closed' : (($ordersByDay[$key] ?? 0) > 0 ? 'open' : 'none'),
                'closing_id' => $closing?->id,
                'paid_amount' => (float) ($summary['paid_amount'] ?? 0),
                'orders' => (int) ($closing ? ($summary['orders_total'] ?? 0) : ($ordersByDay[$key] ?? 0)),
            ];
        })->all();

        $summary = [];

        foreach (self::SUM_FIELDS as $field) {
            $total = $snapshots->sum(fn (array $snapshot) => $snapshot['summary'][$field] ?? 0);
            $summary[$field] = is_float($total) ? round($total, 2) : $total;
        }

        $settlement = ClubSettlement::merge($snapshots->map(fn (array $snapshot) => $snapshot['clubs'] ?? []));

        return [
            'days' => $days,
            'summary' => $summary,
            'closed_days' => $closings->count(),
            'open_days' => collect($days)->where('status', 'open')->count(),
            'products' => DailyClosingPdf::products($snapshots->flatMap(fn (array $snapshot) => $snapshot['orders'] ?? [])->all()),
            'settlement' => $settlement,
            'show_clubs' => $club !== null || count($settlement['clubs']) > 1 || $settlement['transfers'] !== [],
            'helpers' => $this->mergeRows($snapshots, 'helpers', fn (array $row) => ($row['helper_id'] ?? '').'|'.$row['name'], ['amount', 'count']),
            'tips' => $this->mergeRows($snapshots, 'tips', fn (array $row) => $row['key'] ?? $row['name'], ['amount', 'count']),
            'promotions' => $this->mergeRows($snapshots, 'promotions', fn (array $row) => $row['name'].'|'.($row['club_id'] ?? ''), ['quantity', 'revenue', 'savings']),
            'taxes' => $this->taxes($snapshots),
            'discounts' => $this->discountsByReason($snapshots),
            'cash_counts' => $this->cashCounts($closings, $snapshots),
            'club_filter' => $club ? ['id' => $club->id, 'name' => $club->name] : null,
        ];
    }

    /**
     * Umsatz je Steuersatz und Verein über alle Tage (aus den
     * Bruttobeträgen neu berechnet).
     *
     * @param  Collection<string, array<string, mixed>>  $snapshots
     */
    private function taxes(Collection $snapshots): array
    {
        return $snapshots
            ->flatMap(fn (array $snapshot) => $snapshot['taxes'] ?? [])
            ->groupBy(fn (array $row) => (int) ($row['club_id'] ?? 0))
            ->flatMap(fn (Collection $rows, $clubId) => array_map(
                fn (array $row) => ['club_id' => (int) $clubId, ...$row],
                \App\Support\TaxBreakdown::merge([$rows->all()])
            ))
            ->values()
            ->all();
    }

    /**
     * Zeilen gleicher Art über alle Tage addieren.
     *
     * @param  Collection<string, array<string, mixed>>  $snapshots
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    private function mergeRows(Collection $snapshots, string $key, callable $group, array $fields): array
    {
        $rows = [];

        foreach ($snapshots as $snapshot) {
            foreach ($snapshot[$key] ?? [] as $row) {
                $id = $group($row);
                $rows[$id] ??= [...$row, ...array_fill_keys($fields, 0)];

                foreach ($fields as $field) {
                    $rows[$id][$field] += $row[$field] ?? 0;
                }
            }
        }

        return collect($rows)
            ->map(function (array $row) use ($fields): array {
                foreach ($fields as $field) {
                    $row[$field] = is_float($row[$field]) ? round($row[$field], 2) : $row[$field];
                }

                return $row;
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $snapshots
     * @return list<array{reason: string, quantity: int, amount: float}>
     */
    private function discountsByReason(Collection $snapshots): array
    {
        return $snapshots
            ->flatMap(fn (array $snapshot) => $snapshot['discounts'] ?? [])
            ->groupBy(fn (array $discount) => trim((string) ($discount['reason'] ?? '')) ?: 'ohne Begründung')
            ->map(fn (Collection $group, string $reason) => [
                'reason' => $reason,
                'quantity' => (int) $group->sum('quantity'),
                'amount' => round((float) $group->sum('amount'), 2),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * Kassenstürze je Tag (nur gezählte mit Differenz, nicht gezählte
     * werden gemeldet).
     *
     * @param  Collection<string, DailyClosing>  $closings
     * @param  Collection<string, array<string, mixed>>  $snapshots
     * @return list<array{date: string, name: string, counted: bool, expected_amount: float, counted_amount: ?float, difference: ?float}>
     */
    private function cashCounts(Collection $closings, Collection $snapshots): array
    {
        $rows = [];

        foreach ($snapshots as $date => $snapshot) {
            foreach ($snapshot['cash_counts'] ?? [] as $count) {
                $rows[] = [
                    'date' => $closings->get($date)?->business_date->format('d.m.') ?? $date,
                    'name' => $count['name'],
                    'counted' => (bool) ($count['counted'] ?? false),
                    'expected_amount' => (float) ($count['expected_amount'] ?? 0),
                    'counted_amount' => isset($count['counted_amount']) ? (float) $count['counted_amount'] : null,
                    'difference' => isset($count['difference']) ? (float) $count['difference'] : null,
                ];
            }
        }

        return $rows;
    }
}
