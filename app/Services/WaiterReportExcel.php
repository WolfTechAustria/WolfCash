<?php

namespace App\Services;

use App\Models\CashCount;
use App\Models\Club;
use App\Models\OrderItemCancellation;
use App\Models\Payment;
use App\Support\FestivalFigures;
use App\Support\Xlsx;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Kellner-Endauswertung als Excel-Datei: Übersicht je Kellner, Artikel,
 * einzelne Zahlungen, Stornos und Kassenstürze.
 */
class WaiterReportExcel
{
    /** Spalten der Übersicht (Kassensturz nur, wenn eingeschaltet). */
    private const COLUMNS = [
        'booked' => 'Boniert',
        'cancelled' => 'Storniert',
        'discounts' => 'Rabatte',
        'paid' => 'Kassierter Umsatz',
        'cash' => 'Bar',
        'card' => 'Karte',
        'voucher' => 'Bon/Gutschein',
        'helper' => 'Helfer',
        'house' => 'Auf Haus',
        'invoice' => 'Rechnung',
        'deposit' => 'Pfand (Saldo)',
        'tips' => 'Trinkgeld Karte',
        'payments_count' => 'Zahlungen',
    ];

    private const CASH_COLUMNS = [
        'float' => 'Wechselgeld',
        'skimmed' => 'Abgeschöpft',
        'cash_due' => 'Bar abzuliefern',
        'counted' => 'Gezählt',
        'difference' => 'Differenz',
    ];

    public const STATUS_LABELS = [
        'counted' => 'gezählt',
        'open' => 'noch nicht gezählt',
        'none' => '–',
    ];

    public function __construct(private readonly WaiterReport $report) {}

    public function filename(CarbonInterface $from, CarbonInterface $to, ?Club $club = null): string
    {
        return 'kellner-endauswertung-'.$from->format('Y-m-d')
            .($from->isSameDay($to) ? '' : '_'.$to->format('Y-m-d'))
            .($club ? '-'.Str::slug($club->label()) : '')
            .'.xlsx';
    }

    public function render(CarbonInterface $from, CarbonInterface $to, ?Club $club = null): string
    {
        $report = $this->report->build($from, $to, $club);
        $names = $report['rows']->pluck('name', 'key');
        $withCounts = $report['show_cash_counts'];

        $columns = [...self::COLUMNS, ...($withCounts ? self::CASH_COLUMNS : [])];

        $values = fn (array $row): array => array_map(
            fn (string $field) => $field === 'payments_count' ? (int) $row[$field] : (float) $row[$field],
            array_keys($columns)
        );

        $excel = (new Xlsx)
            ->sheet(
                'Kellner',
                ['Kellner', ...array_values($columns), ...($withCounts ? ['Kassensturz'] : [])],
                $report['rows']->map(fn (array $row) => [
                    $row['name'],
                    ...$values($row),
                    ...($withCounts ? [self::STATUS_LABELS[$row['count_status']]] : []),
                ]),
                ['Summe', ...$values($report['totals'])],
            )
            ->sheet(
                'Artikel',
                ['Kellner', 'Produktgruppe', 'Kategorie', 'Artikel', 'Stück', 'Umsatz'],
                $report['rows']->flatMap(fn (array $row) => array_map(
                    fn (array $product) => [$row['name'], $product['group'], $product['category'], $product['name'], $product['quantity'], (float) $product['amount']],
                    $row['products']
                )),
            )
            ->sheet(
                'Zahlungen',
                ['Zeit', 'Kellner', 'Tisch', 'Bestellung', 'Zahlung', 'Zahlungsart', 'Betrag', 'davon Pfand', 'Trinkgeld', 'Helfer', 'Verein'],
                $report['payments']->map(fn (Payment $payment) => [
                    $payment->created_at,
                    $names[WaiterReport::key($payment->device_id, $payment->user_id)],
                    (string) $payment->order?->table?->number,
                    (int) $payment->order_id,
                    (int) $payment->id,
                    Payment::methodLabel($payment->payment_method),
                    (float) $payment->amount,
                    FestivalFigures::depositShare($payment),
                    (float) $payment->tip_amount,
                    $payment->helper?->name,
                    Club::resolve($payment->club_id)->name,
                ]),
            )
            ->sheet(
                'Stornos',
                ['Zeit', 'Kellner', 'Tisch', 'Artikel', 'Stück', 'Betrag', 'Grund'],
                $report['cancellations']->map(fn (OrderItemCancellation $cancellation) => [
                    $cancellation->cancelled_at,
                    $names[WaiterReport::key($cancellation->orderItem->device_id, $cancellation->orderItem->user_id)],
                    (string) $cancellation->orderItem->order?->table?->number,
                    $cancellation->orderItem->product?->name ?? 'Gelöschtes Produkt',
                    (int) $cancellation->quantity,
                    round((float) $cancellation->orderItem->price * $cancellation->quantity, 2),
                    $cancellation->reason,
                ]),
            );

        if ($withCounts) {
            $excel->sheet(
                'Kassensturz',
                ['Tag', 'Kellner', 'Wechselgeld', 'Abgeschöpft', 'Bar laut System', 'Soll', 'Ist', 'Differenz', 'Gezählt um', 'Notiz'],
                $report['cash_counts']->map(fn (CashCount $count) => [
                    $count->business_date->format('d.m.Y'),
                    $names[WaiterReport::key($count->device_id, $count->user_id)],
                    (float) $count->opening_float,
                    $count->skimmedAmount(),
                    ...($count->isCounted()
                        ? [(float) $count->cash_sales, (float) $count->expected_amount, (float) $count->counted_amount, (float) $count->difference, $count->counted_at]
                        : [null, null, null, null, 'noch nicht gezählt']),
                    $count->note,
                ]),
            );
        }

        return $excel->output();
    }
}
