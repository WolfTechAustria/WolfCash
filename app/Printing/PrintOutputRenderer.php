<?php

namespace App\Printing;

use App\Models\PrintOutput;
use App\Models\Setting;
use RuntimeException;

class PrintOutputRenderer
{
    public function render(PrintOutput $output): RenderedPrint
    {
        $output->loadMissing([
            'printJob.order.table',
            'printJob.productionStation',
            'orderItem.product',
        ]);

        if (! $output->printJob) {
            throw new RuntimeException(
                "PrintOutput #{$output->id} besitzt keinen PrintJob."
            );
        }

        $document = match ($output->type) {
            PrintOutput::TYPE_CANCELLATION =>
            $this->renderCancellation($output),

            PrintOutput::TYPE_RECEIPT =>
            $this->renderReceipt($output),

            default =>
            $this->renderProduction($output),
        };

        if ($output->printJob->order?->is_training) {
            $document = TrainingMark::apply(
                $document,
                $output->type === PrintOutput::TYPE_RECEIPT ? TrainingMark::RECEIPT : TrainingMark::PRODUCTION
            );
        }

        return $document;
    }

    private function renderProduction(PrintOutput $output): RenderedPrint
    {
        $payload = $output->payload ?? [];

        $tableNumber =
            $output->printJob?->order?->table?->number
            ?? $payload['table']
            ?? '–';

        $name = $payload['name']
            ?? $output->orderItem?->product?->name
            ?? 'Unbekanntes Produkt';

        $quantity = max(
            1,
            (int) (
                $payload['quantity']
                ?? $output->quantity
            )
        );

        $note = $payload['note']
            ?? $output->orderItem?->note;

        $lines = \App\Printing\ProductionTicketRenderer::pickupLines(
            $output->printJob?->payload['pickup_number'] ?? null
        );

        $lines[] = PrintLine::table('TISCH '.$tableNumber);

        if ($output->printJob->productionStation) {
            $lines[] = strtoupper(
                $output->printJob->productionStation->name
            );
        }

        $lines[] = $output->created_at
            ->format('d.m.Y H:i');

        $origin = $payload['origin']
            ?? $output->printJob->payload['origin']
            ?? null;

        if ($origin) {
            $lines[] = 'Von: '.$origin;
        }

        $lines[] = str_repeat('-', 32);

        $lines[] = PrintLine::product($quantity.'x '.$name);

        if ($note) {
            $lines[] = '  > '.$note;
        }

        $lines[] = str_repeat('-', 32);
        $lines[] = 'Bon #'.$output->print_job_id;
        $lines[] = 'Ausgabe #'.$output->id;

        return new RenderedPrint(
            title: 'Produktionsbon',
            lines: $lines,
            cutPaper: true,
        );
    }

    private function renderCancellation(PrintOutput $output): RenderedPrint
    {
        $payload = $output->payload ?? [];

        $tableNumber =
            $output->printJob?->order?->table?->number
            ?? $payload['table']
            ?? '–';

        $name = $payload['name']
            ?? $output->orderItem?->product?->name
            ?? 'Unbekanntes Produkt';

        $quantity = max(
            1,
            (int) (
                $payload['quantity']
                ?? $output->quantity
            )
        );

        $reason = trim(
            (string) (
                $payload['reason']
                ?? 'Kein Grund angegeben'
            )
        );

        $note = $payload['note']
            ?? $output->orderItem?->note;

        $lines = [
            '*** STORNO ***',
            '',
            PrintLine::table('TISCH '.$tableNumber),
        ];

        if ($output->printJob->productionStation) {
            $lines[] = strtoupper(
                $output->printJob->productionStation->name
            );
        }

        $lines[] = $output->created_at
            ->format('d.m.Y H:i');

        $lines[] = str_repeat('=', 32);

        $lines[] = PrintLine::product($quantity.'x '.$name);

        if ($note) {
            $lines[] = '  > '.$note;
        }

        $lines[] = str_repeat('-', 32);
        $lines[] = 'Grund: '.$reason;

        if (! empty($payload['cancelled_by_name'])) {
            $lines[] =
                'Durch: '.$payload['cancelled_by_name'];
        }

        $lines[] = str_repeat('=', 32);
        $lines[] = 'Originalbon #'.$output->print_job_id;
        $lines[] = 'Stornoausgabe #'.$output->id;

        return new RenderedPrint(
            title: 'Stornobon',
            lines: $lines,
            cutPaper: true,
        );
    }

    private function renderReceipt(PrintOutput $output): RenderedPrint
    {
        $payload = $output->payload ?? [];

        $items = $payload['items'] ?? [];

        $receiptNumber =
            $payload['receipt_number']
            ?? $payload['payment_id']
            ?? $output->id;

        $orderId =
            $payload['order_id']
            ?? $output->printJob?->order_id
            ?? '–';

        $tableNumber =
            $payload['table_number']
            ?? $output->printJob?->order?->table?->number
            ?? '–';

        $paymentMethod = match (
            $payload['payment_method'] ?? ''
        ) {
            'cash' => 'Bar',
            'card' => 'Karte',
            'voucher' => 'Bon/Gutschein',
            'invoice' => 'Rechnung',
            'house' => 'Auf Haus',
            'helper' => 'Helfer',
            default => ucfirst(
                (string) (
                    $payload['payment_method']
                    ?? 'Unbekannt'
                )
            ),
        };

        $paidAt = isset($payload['paid_at'])
            ? \Carbon\Carbon::parse(
                $payload['paid_at']
            )->format('d.m.Y H:i')
            : $output->created_at->format('d.m.Y H:i');

        $amount = (float) (
            $payload['amount'] ?? 0
        );

        /*
         * Überschrift und Vortext kommen aus den Einstellungen des
         * jeweiligen Veranstalters. Ohne eigene Überschrift bleibt
         * "Zahlungsbeleg" der große Titel.
         */
        $title = Setting::receiptTitle();
        $intro = Setting::receiptIntro();

        /*
         * Mehrere Vereine: Hat der kassierende Verein einen eigenen
         * Belegkopf, ersetzt dieser Überschrift und Vortext.
         */
        if (array_key_exists('club_id', $payload)) {
            $club = \App\Models\Club::resolve($payload['club_id']);

            if (filled($club->receipt_title) || filled($club->receipt_intro)) {
                $title = trim((string) $club->receipt_title);
                $intro = trim((string) $club->receipt_intro);
            }
        }

        $headerLines = $intro === ''
            ? []
            : array_map('rtrim', preg_split('/\r\n|\r|\n/', $intro));

        // RKSV-Daten des Belegs (Snapshot) und Stornobeleg
        $rksv = $payload['rksv'] ?? null;
        $isStorno = ($rksv['type'] ?? null) === \App\Models\RksvReceipt::TYPE_STORNO;
        $documentName = match (true) {
            $isStorno => 'Stornobeleg',
            ($rksv['type'] ?? null) === \App\Models\RksvReceipt::TYPE_TRAINING => 'Trainingsbeleg',
            default => 'Zahlungsbeleg',
        };

        if ($title !== '') {
            if ($headerLines !== []) {
                $headerLines[] = '';
            }

            $headerLines[] = $documentName;
        }

        /*
         * Umsatzsteuer nur, wenn der kassierende Verein sie ausweist
         * (Einstellung je Verein, Snapshot im Beleg).
         */
        $vendor = $payload['vendor'] ?? [];
        $showVat = ! empty($vendor['vat_liable']);
        $taxes = $showVat ? ($payload['taxes'] ?? []) : [];

        $lines = [str_repeat('=', 32)];

        if ($showVat) {
            foreach (preg_split('/\r\n|\r|\n/', (string) ($vendor['address'] ?? '')) as $addressLine) {
                if (trim($addressLine) !== '') {
                    $lines[] = trim($addressLine);
                }
            }

            if (! empty($vendor['vat_id'])) {
                $lines[] = 'UID: '.$vendor['vat_id'];
            }

            if (count($lines) > 1) {
                $lines[] = str_repeat('-', 32);
            }
        }

        $lines = [
            ...$lines,

            ...($rksv
                ? ['Kasse: '.$rksv['register_id'], 'Beleg-Nr.: '.$rksv['receipt_number']]
                : ['Beleg: #'.$receiptNumber]),
            ...($isStorno
                ? array_filter([
                    'Storno zu Beleg-Nr.: '.($payload['storno_of'] ?? '–'),
                    filled($payload['storno_reason'] ?? null) ? 'Grund: '.$payload['storno_reason'] : null,
                ])
                : []),
            'Bestellung: #'.$orderId,
            'Tisch: '.$tableNumber,
            'Datum: '.$paidAt,
        ];

        if (! empty($payload['pickup_numbers'])) {
            $lines[] = PrintLine::bold('Abholnummer: '.implode(', ', $payload['pickup_numbers']));
        }

        if (! empty($payload['corrected_at'])) {
            $lines[] = 'Korrigiert: '.\Carbon\Carbon::parse(
                $payload['corrected_at']
            )->format('d.m.Y H:i');
        }

        $lines[] = str_repeat('-', 32);

        $invoiceRecipient = $payload['invoice_recipient'] ?? null;

        if (! empty($invoiceRecipient)) {
            $lines[] = 'Rechnungsempfänger:';

            if (! empty($invoiceRecipient['name'])) {
                $lines[] = $invoiceRecipient['name'];
            }

            if (! empty($invoiceRecipient['address'])) {
                foreach (
                    preg_split('/\r\n|\r|\n/', (string) $invoiceRecipient['address'])
                    as $addressLine
                ) {
                    $lines[] = $addressLine;
                }
            }

            if (! empty($invoiceRecipient['vat_id'])) {
                $lines[] = 'UID: '.$invoiceRecipient['vat_id'];
            }

            $lines[] = str_repeat('-', 32);
        }

        foreach ($items as $item) {
            $quantity = max(
                1,
                (int) ($item['quantity'] ?? 1)
            );

            $name = trim(
                (string) (
                    $item['name']
                    ?? 'Unbekanntes Produkt'
                )
            );

            $unitPrice = (float) (
                $item['unit_price'] ?? 0
            );

            $lineTotal = (float) (
                $item['total']
                ?? ($unitPrice * $quantity)
            );

            $lines[] = $quantity.'x '.$name;

            $lines[] = sprintf(
                '  %s x %s EUR',
                number_format(
                    $quantity,
                    0,
                    ',',
                    '.'
                ),
                number_format(
                    $unitPrice,
                    2,
                    ',',
                    '.'
                )
            );

            $lines[] = rtrim(sprintf(
                '  Summe: %s EUR %s',
                number_format(
                    $lineTotal,
                    2,
                    ',',
                    '.'
                ),
                $showVat ? \App\Support\TaxRate::letter($item['tax_rate'] ?? null) : ''
            ));

            if (! empty($item['note'])) {
                $lines[] = '  > '.$item['note'];
            }
        }

        $lines[] = str_repeat('=', 32);

        $lines[] = sprintf(
            'GESAMT: %s EUR',
            number_format(
                $amount,
                2,
                ',',
                '.'
            )
        );

        $tip = (float) ($payload['tip_amount'] ?? 0);

        if ($tip > 0) {
            $lines[] = sprintf('Trinkgeld: %s EUR', number_format($tip, 2, ',', '.'));
            $lines[] = sprintf('BEZAHLT: %s EUR', number_format($amount + $tip, 2, ',', '.'));
        }

        $lines[] = 'Zahlungsart: '.$paymentMethod;

        if ($taxes !== []) {
            $money = fn (float $value) => number_format($value, 2, ',', '.');

            $lines[] = str_repeat('-', 32);
            $lines[] = sprintf('%-6s%9s%8s%9s', 'Satz', 'Netto', 'USt', 'Brutto');

            foreach ($taxes as $tax) {
                $lines[] = sprintf(
                    '%-6s%9s%8s%9s',
                    ($tax['letter'] ?? '?').' '.\App\Support\TaxRate::key($tax['rate'] ?? null).'%',
                    $money((float) $tax['net']),
                    $money((float) $tax['tax']),
                    $money((float) $tax['gross'])
                );
            }
        }

        $lines[] = str_repeat('=', 32);

        /*
         * RKSV: Stornos zu diesem Beleg (eigene Stornobelege), dann der
         * maschinenlesbare Code als QR-Code.
         */
        if ($rksv) {
            foreach ($payload['cancellations'] ?? [] as $cancellation) {
                if (isset($cancellation['rksv_receipt_number'])) {
                    $lines[] = sprintf(
                        'Storniert: %dx %s (Stornobeleg %s)',
                        (int) ($cancellation['quantity'] ?? 1),
                        (string) ($cancellation['name'] ?? ''),
                        $cancellation['rksv_receipt_number']
                    );
                }
            }

            $lines[] = '';
            $lines[] = PrintLine::qr((string) $rksv['qr']);

            if (! empty($rksv['failed'])) {
                $lines[] = PrintLine::boldCentered(\App\Services\Rksv\RksvService::FAILED_SIGNATURE);
            }
        }

        $lines[] = '';
        $lines[] = 'Vielen Dank!';
        $lines[] = '';

        return new RenderedPrint(
            title: $title !== '' ? $title : $documentName,
            lines: $lines,
            cutPaper: true,
            headerLines: $headerLines,
        );
    }

}
