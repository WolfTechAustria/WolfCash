<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Product;
use App\Jobs\ProcessPrintJob;
use App\Models\Printer;
use App\Models\Setting;

class PrintService
{
    public function createProductionJobs(Order $order, array $orderItems): void
    {
        $jobsByStation = [];

        /*
         * Alle Positionen eines Bonierungsvorgangs stammen vom selben
         * Gerät. Der Name wird als Snapshot mitgegeben, damit spätere
         * Umbenennungen alte Bons nicht verändern.
         */
        $origin = isset($orderItems[0])
            ? $orderItems[0]->origin_label
            : null;

        $pickupNumber = self::pickupNumber($orderItems);

        foreach ($orderItems as $orderItem) {
            $product = $orderItem->product()
                ->with([
                    'category.printer',
                    'category.productionStation',
                ])
                ->first();

            if (! $product) {
                continue;
            }

            if ($product->print_mode === Product::PRINT_NONE) {
                continue;
            }

            $category = $product->category;

            if (! $category) {
                continue;
            }

            $station = $category->productionStation;
            $printer = $category->printer;

            if (! $station) {
                continue;
            }

            $stationId = $station->id;

            /*
             * Pro Station UND Drucker ein Bon: Kategorien einer Station
             * können unterschiedliche Drucker (bzw. Auslöser) haben. Sonst
             * würde die erste Position Drucker und Auslöser für alle
             * bestimmen – z. B. ein Monitor-Gericht sofort gedruckt.
             */
            $jobKey = $stationId.':'.($printer?->id ?? 'none');

            if (! isset($jobsByStation[$jobKey])) {
                $jobsByStation[$jobKey] = [
                    'printer_id' => $printer?->id,
                    'printer_active' => (bool) $printer?->is_active,
                    'print_trigger' => $printer?->print_trigger ?? Printer::PRINT_TRIGGER_IMMEDIATE,
                    'production_station_id' => $stationId,
                    'items' => [],
                ];
            }

            $jobsByStation[$jobKey]['items'][] = [
                'order_item_id' => $orderItem->id,
                'name' => $product->name,
                'quantity' => $orderItem->quantity,
                'note' => $orderItem->note,
                'print_mode' => $product->print_mode,
            ];
        }

        foreach ($jobsByStation as $jobData) {
            if (empty($jobData['items'])) {
                continue;
            }

            /*
             * Ohne (aktiven) Drucker gibt es nichts zu drucken – der Bon
             * existiert dann nur am Küchenmonitor. Ein deaktivierter
             * Sofortdrucker würde den Bon sonst nirgends erscheinen lassen.
             */
            $hasPrinter = $jobData['printer_id'] !== null
                && $jobData['printer_active'];

            $printImmediately = $hasPrinter
                && $jobData['print_trigger'] === Printer::PRINT_TRIGGER_IMMEDIATE;

            $printJob = PrintJob::create([
                'order_id' => $order->id,
                'printer_id' => $jobData['printer_id'],
                'production_station_id' => $jobData['production_station_id'],
                'type' => PrintJob::TYPE_PRODUCTION,
                'status' => PrintJob::STATUS_PENDING,
                'ready_to_print' => $printImmediately,
                /*
                 * Sofort gedruckte Bons liegen der Küche schon auf Papier
                 * vor, am Monitor würden sie nur doppelt auftauchen.
                 */
                'show_on_monitor' => ! $printImmediately,
                'payload' => [
                    'order_id' => $order->id,
                    'table' => $order->table?->number,
                    'pickup_number' => $pickupNumber,
                    'origin' => $origin,
                    'items' => $jobData['items'],
                ],
            ]);

            /*
            * Nur sofort druckbare Jobs jetzt an die Queue senden.
            * Verzögerte Jobs werden später vom Küchenmonitor freigegeben.
            */
            if($printImmediately) {
                ProcessPrintJob::dispatch($printJob->id)
                    ->afterCommit();
            } else {
                ProductionBoard::changed($printJob->production_station_id);
            }
        }
    }

    /**
     * Erzeugt für eine stationäre Selbstbedienungskasse einen
     * Bestellbon auf dem fest konfigurierten Selbstbedienungs-Drucker,
     * statt Produktionsbons an die Stationsdrucker zu senden.
     *
     * @param array<int, \App\Models\OrderItem> $orderItems
     */
    public function createStationaryOrderJob(
        Order $order,
        array $orderItems,
        bool $printIndividually = false
    ): void {
        $items = [];

        foreach ($orderItems as $orderItem) {
            // Pfand ist kein Bon
            if ($orderItem->is_deposit) {
                continue;
            }

            $product = $orderItem->product;

            $items[] = [
                'order_item_id' => $orderItem->id,
                'product_id' => $orderItem->product_id,
                'name' => $product?->name ?? 'Unbekanntes Produkt',
                'quantity' => $orderItem->quantity,
                'note' => $orderItem->note,
            ];
        }

        if ($items === []) {
            return;
        }

        $printerId = (int) ($order->table?->printer_id ?: Setting::stationaryPrinterId());

        $printJob = PrintJob::create([
            'order_id' => $order->id,
            'printer_id' => $printerId > 0 ? $printerId : null,
            'production_station_id' => null,
            'type' => PrintJob::TYPE_STATIONARY_ORDER,
            'status' => PrintJob::STATUS_PENDING,
            'ready_to_print' => true,
            'payload' => [
                'order_id' => $order->id,
                'table' => $order->table?->number,
                'pickup_number' => self::pickupNumber($orderItems),
                'items' => $items,
                'print_individually' => $printIndividually,
            ],
        ]);

        ProcessPrintJob::dispatch($printJob->id)
            ->afterCommit();
    }

    /**
     * Abholnummer der bonierten Positionen (siehe PickupService::issue).
     *
     * @param  array<int, \App\Models\OrderItem>  $orderItems
     */
    private static function pickupNumber(array $orderItems): ?int
    {
        foreach ($orderItems as $orderItem) {
            if ($orderItem->pickup_ticket_id) {
                return (int) $orderItem->pickupTicket?->number ?: null;
            }
        }

        return null;
    }
}
