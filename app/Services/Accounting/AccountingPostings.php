<?php

namespace App\Services\Accounting;

use App\Models\CashCount;
use App\Models\Club;
use App\Models\DailyClosing;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\ClubSettlement;
use App\Support\AccountingConfig;
use App\Support\TaxRate;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Buchungen eines Vereins für die Buchhaltung, unabhängig vom Dateiformat.
 *
 * Nur abgeschlossene Geschäftstage: Deren Zahlungen ändern sich nicht
 * mehr, ein erneuter Export liefert dieselben Buchungen. Zugeordnet wird
 * nach dem Tag der Zahlung.
 *
 * Je Tag wird zusammengefasst nach Geldkonto, Gegenkonto und Steuersatz:
 *  - Umsatz:       Kassa/Karte/Forderung an Erlöse
 *  - Pfand:        Kassa/Karte/Forderung an Pfand
 *  - Trinkgeld:    Karte an Trinkgeld
 *  - Mehrere Vereine: Der kassierende Verein bucht Geldkonto an
 *    Verrechnung, der Verein der Artikel Verrechnung an Erlöse.
 *
 * Nicht gebucht werden eingelöste Bons (beim Bonverkauf schon gebucht)
 * sowie Helfer und „Auf Haus“ (kein Geld); sie werden nur ausgewiesen.
 */
class AccountingPostings
{
    private const MONEY_ACCOUNTS = [
        Payment::CASH => 'cash',
        Payment::CARD => 'card',
        Payment::INVOICE => 'invoice',
    ];

    public function __construct(private readonly ClubSettlement $settlement) {}

    /**
     * account = Soll-Konto, contra = Haben-Konto (Schlüssel aus
     * AccountingConfig::ACCOUNTS); negativer Betrag = umgekehrt.
     *
     * @return array{
     *     postings: list<array{date: string, number: int, account: string, contra: string, rate: ?float, amount: float, net: float, tax: float, text: string}>,
     *     closed_days: list<string>,
     *     open_days: list<string>,
     *     skipped: array{voucher: float, helper: float, house: float, cash_difference: float},
     *     unassigned: int,
     * }
     */
    public function build(Club $club, CarbonInterface $from, CarbonInterface $to, AccountingConfig $config): array
    {
        $closed = DailyClosing::query()
            ->whereDate('business_date', '>=', $from)
            ->whereDate('business_date', '<=', $to)
            ->orderBy('business_date')
            ->get(['id', 'business_date'])
            ->map(fn (DailyClosing $closing) => $closing->business_date->toDateString())
            ->all();

        $paymentDays = Payment::query()->live()
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->selectRaw('date(created_at) as day')
            ->distinct()
            ->toBase()
            ->pluck('day')
            ->map(fn ($day) => (string) $day)
            ->sort()
            ->all();

        $result = [
            'postings' => [],
            'closed_days' => $closed,
            'open_days' => array_values(array_diff($paymentDays, $closed)),
            'skipped' => ['voucher' => 0.0, 'helper' => 0.0, 'house' => 0.0, 'cash_difference' => 0.0],
            'unassigned' => 0,
        ];

        foreach ($closed as $day) {
            $this->day($club, Carbon::parse($day), $config, $result);
        }

        $result['skipped'] = array_map(fn (float $amount) => round($amount, 2), $result['skipped']);

        return $result;
    }

    /** @param  array<string, mixed>  $result */
    private function day(Club $club, Carbon $day, AccountingConfig $config, array &$result): void
    {
        $payments = Payment::query()->live()
            ->with(['items', 'order.items'])
            ->whereDate('created_at', $day)
            ->orderBy('id')
            ->get();

        $sums = [];

        $add = function (string $account, string $contra, ?float $rate, float $amount, string $text, string $group = '') use (&$sums): void {
            $key = implode('|', [$group, $account, $contra, $rate ?? 'none']);
            $sums[$key] ??= ['account' => $account, 'contra' => $contra, 'rate' => $rate, 'amount' => 0.0, 'text' => $text];
            $sums[$key]['amount'] += $amount;
        };

        foreach ($payments as $payment) {
            $collects = Club::resolveId($payment->club_id) === $club->id;
            $method = (string) $payment->payment_method;

            if ($method === Payment::VOUCHER) {
                $result['skipped']['voucher'] += $collects ? (float) $payment->amount : 0;

                continue;
            }

            $shares = $this->settlement->shares($payment);
            $own = (float) ($shares[$club->id] ?? 0);

            if (! isset(self::MONEY_ACCOUNTS[$method])) {
                $result['skipped'][$method === Payment::HELPER ? 'helper' : 'house'] += $own;

                continue;
            }

            if (! $collects && abs($own) < 0.005) {
                continue;
            }

            $money = self::MONEY_ACCOUNTS[$method];
            $label = ['cash' => 'bar', 'card' => 'Karte', 'invoice' => 'Rechnung'][$money];

            // Rechnungen einzeln, damit der Zahlungseingang zuordenbar ist
            $group = $money === 'invoice' ? (string) $payment->id : '';
            $label .= $group !== '' ? rtrim(' '.$payment->invoice_recipient_name) : '';

            if ($collects) {
                foreach ($this->deposits($payment, $club) as [$rate, $amount]) {
                    $add($money, 'deposit', $rate, $amount, 'Pfand '.$label, $group);
                }

                foreach ($shares as $owner => $share) {
                    if ($owner !== $club->id) {
                        $add($money, 'clearing', null, $share, 'Verrechnung Vereine '.$label, $group);
                    }
                }

                if ((float) $payment->tip_amount > 0) {
                    $add($money, 'tips', null, (float) $payment->tip_amount, 'Trinkgeld '.$label, $group);
                }
            }

            [$rates, $assigned] = $this->revenueByRate($payment, $club, $own);
            $result['unassigned'] += $assigned ? 0 : 1;

            foreach ($rates as [$rate, $amount]) {
                $text = 'Erlöse '.($rate === null ? '' : TaxRate::label($rate).' ').$label;

                $add($collects ? $money : 'clearing', AccountingConfig::revenueKey($rate), $rate, $amount, $text, $group);
            }
        }

        $difference = round((float) CashCount::query()
            ->whereDate('business_date', $day)
            ->whereNotNull('counted_at')
            ->get()
            ->filter(fn (CashCount $count) => Club::resolveId($count->club_id) === $club->id)
            ->sum('difference'), 2);

        if ($config->account('cash_difference') !== '') {
            $add('cash', 'cash_difference', null, $difference, 'Kassendifferenz');
        } else {
            $result['skipped']['cash_difference'] += $difference;
        }

        $number = 0;

        foreach ($sums as $posting) {
            $amount = round($posting['amount'], 2);

            if (abs($amount) < 0.005) {
                continue;
            }

            $net = round($amount / (1 + ($posting['rate'] ?? 0) / 100), 2);

            $result['postings'][] = [
                ...$posting,
                'date' => $day->toDateString(),
                // höchstens 9 Ziffern (BMD): JJMMTT + laufende Nummer
                'number' => (int) ($day->format('ymd').str_pad((string) ++$number, 3, '0', STR_PAD_LEFT)),
                'amount' => $amount,
                'net' => $net,
                'tax' => round($amount - $net, 2),
            ];
        }
    }

    /**
     * Anteil des Vereins an einer Zahlung, aufgeteilt auf Steuersätze.
     *
     * @return array{0: list<array{0: ?float, 1: float}>, 1: bool}  false = Positionen fehlen
     */
    private function revenueByRate(Payment $payment, Club $club, float $share): array
    {
        if (abs($share) < 0.005) {
            return [[], true];
        }

        $items = $payment->items->isNotEmpty() ? $payment->items : ($payment->order?->items ?? collect());

        $weights = $items
            ->filter(fn (OrderItem $item) => ! $item->is_deposit
                && (float) $item->price > 0
                && $item->open_quantity > 0
                && Club::resolveId($item->club_id) === $club->id)
            ->groupBy(fn (OrderItem $item) => TaxRate::key($item->tax_rate))
            ->map(fn (Collection $group) => (float) $group->sum(fn (OrderItem $item) => (float) $item->price * $item->open_quantity))
            ->all();

        $found = $weights !== [];

        if (! $club->vat_liable) {
            return [[[null, $share]], $found];
        }

        if (! $found) {
            return [[[TaxRate::DEFAULT, $share]], false];
        }

        $total = array_sum($weights);
        $rest = $share;
        $rates = [];

        foreach ($weights as $rate => $weight) {
            // Rundungsrest beim letzten Satz, damit die Summe stimmt
            $amount = $rate === array_key_last($weights) ? round($rest, 2) : round($share * $weight / $total, 2);
            $rest -= $amount;
            $rates[] = [(float) $rate, $amount];
        }

        return [$rates, true];
    }

    /** @return list<array{0: ?float, 1: float}> */
    private function deposits(Payment $payment, Club $club): array
    {
        return $payment->items
            ->filter(fn (OrderItem $item) => $item->is_deposit)
            ->groupBy(fn (OrderItem $item) => TaxRate::key($item->tax_rate))
            ->map(fn (Collection $group, $rate) => [
                $club->vat_liable ? (float) $rate : null,
                round((float) $group->sum(fn (OrderItem $item) => (float) $item->price * $item->open_quantity), 2),
            ])
            ->values()
            ->all();
    }
}
