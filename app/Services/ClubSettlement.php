<?php

namespace App\Services;

use App\Models\Club;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Support\FestivalFigures;
use Illuminate\Support\Collection;

/**
 * Abrechnung je Verein und Verrechnung zwischen Vereinen.
 *
 * - Wem der Umsatz gehört, bestimmen die bezahlten Positionen
 *   (order_items.club_id, Snapshot aus der Kategorie).
 * - Wer das Geld hat, bestimmt die Zahlung (payments.club_id: Gerät,
 *   Kartenterminal bzw. SumUp-Konto, Self-Order-Tisch).
 *
 * Jede Zahlung wird anteilig auf die Vereine ihrer Positionen verteilt,
 * damit auch Teilzahlungen und Reduktionen stimmen. Hat ein Verein Geld
 * eines anderen eingenommen (bar, Karte, Rechnung), entsteht eine
 * Forderung; Forderungen in beide Richtungen werden gegeneinander
 * aufgerechnet. Bons und „Auf Haus“ bewegen kein Geld.
 */
class ClubSettlement
{
    /**
     * @param  Collection<int, Payment>  $payments  mit items (bzw. order.items)
     * @return array{
     *     clubs: list<array{id: int, name: string, short_name: ?string, color: ?string, revenue: float, cash: float, card: float, invoice: float, house: float, voucher: float, collected: float, owned: float, balance: float}>,
     *     transfers: list<array{from_id: int, from: string, to_id: int, to: string, amount: float}>,
     * }
     */
    public function build(Collection $payments): array
    {
        $clubs = [];
        $owed = [];

        $row = function (int $clubId) use (&$clubs): void {
            if (! isset($clubs[$clubId])) {
                $club = Club::resolve($clubId);

                $clubs[$clubId] = [
                    'id' => $club->id,
                    'name' => $club->name,
                    'short_name' => $club->short_name,
                    'color' => $club->color,
                    'revenue' => 0.0,
                    'cash' => 0.0,
                    'card' => 0.0,
                    'invoice' => 0.0,
                    'house' => 0.0,
                    'voucher' => 0.0,
                    'helper' => 0.0,
                    'deposit' => 0.0,
                    'collected' => 0.0,
                    'owned' => 0.0,
                ];
            }
        };

        foreach ($payments as $payment) {
            $amount = (float) $payment->amount;
            $collector = Club::resolveId($payment->club_id);
            $method = (string) $payment->payment_method;

            $row($collector);

            if (in_array($method, [Payment::CASH, Payment::CARD, Payment::INVOICE, Payment::HOUSE, Payment::VOUCHER, Payment::HELPER], true)) {
                $clubs[$collector][$method] += $amount;
            }

            // Eingelöste Bons sind bereits beim Verkauf als Umsatz gezählt.
            if ($method === Payment::VOUCHER) {
                continue;
            }

            $isMoney = in_array($method, Payment::MONEY_METHODS, true);

            /*
             * Pfand bleibt beim kassierenden Verein (er zahlt auch die
             * Rückgaben aus): kein Umsatz, nicht in der Verrechnung.
             */
            $deposit = FestivalFigures::depositShare($payment);
            $clubs[$collector]['deposit'] += $deposit;

            if ($isMoney) {
                $clubs[$collector]['collected'] += $amount - $deposit;
            }

            foreach ($this->shares($payment, $collector) as $owner => $share) {
                $row($owner);

                $clubs[$owner]['revenue'] += $share;

                if (! $isMoney) {
                    continue;
                }

                $clubs[$owner]['owned'] += $share;

                if ($owner !== $collector) {
                    $owed[$collector][$owner] = ($owed[$collector][$owner] ?? 0) + $share;
                }
            }
        }

        $transfers = [];
        $ids = array_keys($clubs);

        foreach ($ids as $i => $a) {
            foreach (array_slice($ids, $i + 1) as $b) {
                $net = round(($owed[$a][$b] ?? 0) - ($owed[$b][$a] ?? 0), 2);

                if (abs($net) < 0.005) {
                    continue;
                }

                [$from, $to] = $net > 0 ? [$a, $b] : [$b, $a];

                $transfers[] = [
                    'from_id' => $from,
                    'from' => $clubs[$from]['name'],
                    'to_id' => $to,
                    'to' => $clubs[$to]['name'],
                    'amount' => abs($net),
                ];
            }
        }

        $order = Club::ordered()->pluck('id')->flip();

        $rows = collect($clubs)
            ->map(function (array $club): array {
                foreach (['revenue', 'cash', 'card', 'invoice', 'house', 'voucher', 'helper', 'deposit', 'collected', 'owned'] as $key) {
                    $club[$key] = round($club[$key], 2);
                }

                // > 0: hat Geld anderer Vereine eingenommen und zahlt aus
                $club['balance'] = round($club['collected'] - $club['owned'], 2);

                return $club;
            })
            ->sortBy(fn (array $club) => $order[$club['id']] ?? PHP_INT_MAX)
            ->values()
            ->all();

        usort($transfers, fn (array $x, array $y) => $y['amount'] <=> $x['amount']);

        return [
            'clubs' => $rows,
            'transfers' => $transfers,
        ];
    }

    /**
     * Abrechnungen mehrerer Tage (z. B. einer Veranstaltung) zu einer
     * zusammenfassen: Zeilen je Verein addieren, Verrechnungen je
     * Vereinspaar saldieren.
     *
     * @param  iterable<array{clubs?: list<array<string, mixed>>, transfers?: list<array<string, mixed>>}>  $settlements
     * @return array{clubs: list<array<string, mixed>>, transfers: list<array<string, mixed>>}
     */
    public static function merge(iterable $settlements): array
    {
        $fields = ['revenue', 'cash', 'card', 'invoice', 'house', 'voucher', 'helper', 'deposit', 'collected', 'owned'];
        $rows = [];
        $net = [];

        foreach ($settlements as $settlement) {
            foreach ($settlement['clubs'] ?? [] as $club) {
                $id = (int) $club['id'];
                $rows[$id] ??= [...$club, ...array_fill_keys($fields, 0.0)];

                foreach ($fields as $field) {
                    $rows[$id][$field] += (float) ($club[$field] ?? 0);
                }
            }

            foreach ($settlement['transfers'] ?? [] as $transfer) {
                [$from, $to] = [(int) $transfer['from_id'], (int) $transfer['to_id']];
                [$a, $b, $sign] = $from < $to ? [$from, $to, 1] : [$to, $from, -1];

                $net[$a.'-'.$b] = [
                    'a' => $a,
                    'b' => $b,
                    'names' => [$from => $transfer['from'], $to => $transfer['to']] + ($net[$a.'-'.$b]['names'] ?? []),
                    'amount' => ($net[$a.'-'.$b]['amount'] ?? 0) + $sign * (float) $transfer['amount'],
                ];
            }
        }

        $transfers = [];

        foreach ($net as $pair) {
            $amount = round($pair['amount'], 2);

            if (abs($amount) < 0.005) {
                continue;
            }

            [$from, $to] = $amount > 0 ? [$pair['a'], $pair['b']] : [$pair['b'], $pair['a']];

            $transfers[] = [
                'from_id' => $from,
                'from' => $rows[$from]['name'] ?? $pair['names'][$from] ?? '',
                'to_id' => $to,
                'to' => $rows[$to]['name'] ?? $pair['names'][$to] ?? '',
                'amount' => abs($amount),
            ];
        }

        usort($transfers, fn (array $x, array $y) => $y['amount'] <=> $x['amount']);

        $order = Club::ordered()->pluck('id')->flip();

        return [
            'clubs' => collect($rows)
                ->map(function (array $club) use ($fields): array {
                    foreach ($fields as $field) {
                        $club[$field] = round($club[$field], 2);
                    }

                    $club['balance'] = round($club['collected'] - $club['owned'], 2);

                    return $club;
                })
                ->sortBy(fn (array $club) => $order[$club['id']] ?? PHP_INT_MAX)
                ->values()
                ->all(),
            'transfers' => $transfers,
        ];
    }

    /**
     * Nur die Zahlen eines Vereins: seine Zeile und die Verrechnungen,
     * an denen er beteiligt ist.
     *
     * @param  array{clubs: list<array<string, mixed>>, transfers: list<array<string, mixed>>}  $settlement
     * @return array{clubs: list<array<string, mixed>>, transfers: list<array<string, mixed>>}
     */
    public static function only(array $settlement, int $clubId): array
    {
        return [
            'clubs' => array_values(array_filter(
                $settlement['clubs'] ?? [],
                fn (array $club) => (int) $club['id'] === $clubId
            )),
            'transfers' => array_values(array_filter(
                $settlement['transfers'] ?? [],
                fn (array $transfer) => (int) $transfer['from_id'] === $clubId || (int) $transfer['to_id'] === $clubId
            )),
        ];
    }

    /**
     * Anteil je Verein (aufgelöste ID => Betrag) an einer Zahlung.
     *
     * @return array<int, float>
     */
    public function shares(Payment $payment, ?int $collector = null): array
    {
        // Ohne Pfand: nur der Umsatz wird auf die Vereine verteilt
        $amount = round((float) $payment->amount - FestivalFigures::depositShare($payment), 2);
        $collector ??= Club::resolveId($payment->club_id);

        $items = $payment->relationLoaded('items') ? $payment->items : $payment->items()->get();

        /*
         * Ältere Zahlungen ohne zugeordnete Positionen: die Positionen
         * der Bestellung (Self-Order: eine Bestellung = eine Zahlung).
         */
        if ($items->isEmpty() && $payment->order) {
            $items = $payment->order->items;
        }

        $weights = $this->weights($items, fn (OrderItem $item) => max(0, (int) $item->quantity - (int) $item->cancelled_quantity));

        if (array_sum($weights) <= 0) {
            $weights = $this->weights($items, fn (OrderItem $item) => (int) $item->quantity);
        }

        $total = array_sum($weights);

        if ($total <= 0) {
            return [$collector => $amount];
        }

        $shares = [];
        $assigned = 0.0;
        $owners = array_keys($weights);

        foreach ($owners as $index => $owner) {
            // Rundungsrest beim letzten Verein, damit die Summe stimmt
            $share = $index === count($owners) - 1
                ? round($amount - $assigned, 2)
                : round($amount * $weights[$owner] / $total, 2);

            $shares[$owner] = $share;
            $assigned += $share;
        }

        return $shares;
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @param  callable(OrderItem): int  $quantity
     * @return array<int, float>
     */
    private function weights(Collection $items, callable $quantity): array
    {
        $weights = [];

        foreach ($items as $item) {
            if ($item->is_deposit) {
                continue;
            }

            $value = (float) $item->price * $quantity($item);

            if ($value <= 0) {
                continue;
            }

            $owner = Club::resolveId($item->club_id);
            $weights[$owner] = ($weights[$owner] ?? 0) + $value;
        }

        ksort($weights);

        return $weights;
    }
}
