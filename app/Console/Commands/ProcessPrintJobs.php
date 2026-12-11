<?php

namespace App\Console\Commands;

use App\Models\PrintJob;
use App\Services\PrintJobProcessor;
use Illuminate\Console\Command;
use Throwable;

/**
 * Auffangnetz für liegen gebliebene Druckaufträge.
 *
 * Normalerweise druckt der Druck-Worker (Queue "printing") jeden Auftrag
 * sofort. Hängt ein Auftrag trotzdem länger offen (Worker gestoppt, Queue-
 * Job verloren), druckt ihn dieser Befehl. Frische Aufträge lässt er dem
 * Worker; doppelte Ausdrucke verhindert die Reservierung im
 * PrintJobProcessor.
 */
class ProcessPrintJobs extends Command
{
    protected $signature = 'print:process
        {--limit=20 : Höchstens so viele Aufträge pro Lauf}
        {--stale=2 : Nur Aufträge, die seit mindestens so vielen Minuten offen sind}';

    protected $description = 'Liegen gebliebene Druckaufträge drucken';

    public function handle(PrintJobProcessor $processor): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $staleMinutes = max(0, (int) $this->option('stale'));

        $jobs = PrintJob::query()
            ->where('status', PrintJob::STATUS_PENDING)
            ->where('ready_to_print', true)
            ->whereNotNull('printer_id')
            ->where('updated_at', '<=', now()->subMinutes($staleMinutes))
            ->oldest()
            ->limit($limit)
            ->get();

        if ($jobs->isEmpty()) {
            $this->line('Keine liegen gebliebenen Druckaufträge.');

            return self::SUCCESS;
        }

        foreach ($jobs as $job) {
            try {
                if (! $processor->process($job)) {
                    $this->line("Druckauftrag #{$job->id} wird bereits gedruckt – übersprungen.");

                    continue;
                }

                $job->refresh();

                if ($job->status === PrintJob::STATUS_PRINTED) {
                    $this->info("Druckauftrag #{$job->id} gedruckt.");
                } else {
                    $this->error("Druckauftrag #{$job->id} fehlgeschlagen: {$job->error_message}");
                }
            } catch (Throwable $exception) {
                $this->error("Druckauftrag #{$job->id} fehlgeschlagen: {$exception->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
