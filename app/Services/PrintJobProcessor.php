<?php

namespace App\Services;

use App\Models\PrintJob;
use App\Printing\PrintTransport;
use App\Printing\ProductionTicketRenderer;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class PrintJobProcessor
{
    public function __construct(
        private readonly ProductionTicketRenderer $renderer,
        private readonly PrintTransport $transport,
    ) {
    }

    /*
     * Gilt ein Auftrag mit Status "printing" als liegen geblieben (Prozess
     * abgestürzt, Server neu gestartet). Ein echter Druck dauert Sekunden.
     */
    public const STALE_PRINTING_MINUTES = 5;

    /**
     * Druckt den Auftrag, sofern dieser Aufruf ihn für sich reservieren
     * kann.
     *
     * Druck-Worker (Queue) und print:process können denselben Auftrag
     * gleichzeitig sehen. Damit er nur einmal gedruckt wird, setzt die
     * Reservierung den Status in einem einzigen bedingten UPDATE auf
     * "printing" – nur einer der beiden bekommt dabei eine Zeile.
     *
     * @return bool false, wenn ein anderer Prozess den Auftrag bereits
     *              druckt oder gedruckt hat (nichts getan)
     */
    public function process(PrintJob $job): bool
    {
        if ($job->status === PrintJob::STATUS_PRINTED) {
            return false;
        }

        if (! $job->printer_id) {
            $this->markAsFailed(
                $job,
                'Dem Druckauftrag ist kein Drucker zugewiesen.'
            );

            return true;
        }

        $job->loadMissing([
            'printer',
            'order.table',
            'order.items.product',
            'productionStation',
        ]);

        if (! $job->printer) {
            $this->markAsFailed(
                $job,
                "Der zugewiesene Drucker #{$job->printer_id} wurde nicht gefunden."
            );

            return true;
        }

        if (! $job->order) {
            $this->markAsFailed(
                $job,
                'Die zum Druckauftrag gehörende Bestellung wurde nicht gefunden.'
            );

            return true;
        }

        if (! $this->claim($job)) {
            return false;
        }

        try {
            /*
             * Ein PrintJob kann jetzt mehrere physische
             * Dokumente beziehungsweise Papierbons erzeugen.
             */
            $documents = $this->renderer->render($job);

            if ($documents === []) {
                throw new RuntimeException(
                    'Der Renderer hat keine Druckdokumente erzeugt.'
                );
            }

            foreach ($documents as $document) {
                $this->transport->print(
                    $job->printer,
                    $document
                );
            }

            $job->update([
                'status' => PrintJob::STATUS_PRINTED,
                'printed_at' => now(),
                'error_message' => null,
            ]);

            Log::info(
                'Druckauftrag erfolgreich verarbeitet.',
                [
                    'print_job_id' => $job->id,
                    'printer_id' => $job->printer_id,
                    'order_id' => $job->order_id,
                    'document_count' => count($documents),
                ]
            );

            return true;
        } catch (Throwable $exception) {
            $this->markAsFailed(
                $job,
                $exception->getMessage()
            );

            Log::error(
                'Druckauftrag fehlgeschlagen.',
                [
                    'print_job_id' => $job->id,
                    'printer_id' => $job->printer_id,
                    'order_id' => $job->order_id,
                    'exception' => $exception,
                ]
            );

            throw new RuntimeException(
                sprintf(
                    'PrintJob #%d konnte nicht verarbeitet werden: %s',
                    $job->id,
                    $exception->getMessage()
                ),
                previous: $exception
            );
        }
    }

    /*
     * Offen (pending), fehlgeschlagen (Queue-Wiederholung, "Erneut
     * drucken") oder liegen gebliebenes "printing" darf übernommen werden.
     */
    private function claim(PrintJob $job): bool
    {
        $now = now();

        $claimed = PrintJob::query()
            ->whereKey($job->getKey())
            ->where(fn ($query) => $query
                ->whereIn('status', [PrintJob::STATUS_PENDING, PrintJob::STATUS_FAILED])
                ->orWhere(fn ($query) => $query
                    ->where('status', PrintJob::STATUS_PRINTING)
                    ->where('updated_at', '<', $now->copy()->subMinutes(self::STALE_PRINTING_MINUTES))))
            ->update([
                'status' => PrintJob::STATUS_PRINTING,
                'error_message' => null,
                'updated_at' => $now,
            ]);

        if ($claimed === 0) {
            return false;
        }

        $job->forceFill([
            'status' => PrintJob::STATUS_PRINTING,
            'error_message' => null,
            'updated_at' => $now,
        ])->syncOriginal();

        return true;
    }

    private function markAsFailed(
        PrintJob $job,
        string $message
    ): void {
        $job->update([
            'status' => PrintJob::STATUS_FAILED,
            'error_message' => $message,
        ]);
    }
}
