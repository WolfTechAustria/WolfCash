<?php

namespace App\Printing;

use App\Models\Printer;

/**
 * Wählt den Weg je nach Anschlussart des Druckers: Cloud-Drucker (Star
 * CloudPRNT, Epson Server Direct Print)
 * holen ihre Bons selbst ab, alle anderen gehen an den über PRINT_DRIVER
 * eingestellten Treiber (Netzwerk oder Simulation).
 */
class PrinterRoutingTransport implements PrintTransport
{
    public function __construct(
        private readonly PrintTransport $direct,
        private readonly CloudPrintQueueTransport $cloud,
    ) {
    }

    public function print(
        Printer $printer,
        RenderedPrint $document
    ): void {
        if ($printer->isCloud()) {
            $this->cloud->print($printer, $document);

            return;
        }

        $this->direct->print($printer, $document);
    }
}
