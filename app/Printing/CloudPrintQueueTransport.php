<?php

namespace App\Printing;

use App\Models\CloudPrintDocument;
use App\Models\Printer;
use RuntimeException;

/**
 * Legt den Bon für einen Cloud-Drucker (CloudPRNT, Epson SDP) bereit. Der Drucker holt ihn
 * beim nächsten Abfragen selbst ab; ist er gerade offline, druckt er ihn,
 * sobald er wieder erreichbar ist.
 */
class CloudPrintQueueTransport implements PrintTransport
{
    /*
     * Gedruckte Bons werden nur zur Fehlersuche kurz aufgehoben.
     */
    private const KEEP_PRINTED_DAYS = 7;

    public function print(
        Printer $printer,
        RenderedPrint $document
    ): void {
        if (! $printer->is_active) {
            throw new RuntimeException(
                "Drucker {$printer->name} ist deaktiviert."
            );
        }

        CloudPrintDocument::create([
            'printer_id' => $printer->id,
            'payload' => $document->toArray(),
            'status' => CloudPrintDocument::STATUS_QUEUED,
        ]);

        CloudPrintDocument::query()
            ->where('printer_id', $printer->id)
            ->where('status', CloudPrintDocument::STATUS_PRINTED)
            ->where('printed_at', '<', now()->subDays(self::KEEP_PRINTED_DAYS))
            ->delete();
    }
}
