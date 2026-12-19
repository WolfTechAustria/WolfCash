<?php

namespace App\Livewire\Admin\FailedJobs;

use App\Livewire\Concerns\AdminOnly;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Livewire\Component;
use Throwable;

/**
 * Fehlgeschlagene Hintergrund-Jobs (Tabelle failed_jobs) ansehen,
 * erneut versuchen und löschen – statt "php artisan queue:failed".
 */
class Index extends Component
{
    use AdminOnly;

    /** Höchstens so viele Jobs anzeigen (neueste zuerst). */
    public const LIMIT = 200;

    /** @var list<string> */
    public array $expanded = [];

    public function toggle(string $id): void
    {
        $this->expanded = in_array($id, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$id]))
            : [...$this->expanded, $id];
    }

    public function retry(string $id): void
    {
        $job = $this->failer()->find($id);

        if (! $job) {
            return;
        }

        try {
            Artisan::call('queue:retry', ['id' => [$id]]);
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('failedJobs', 'Job konnte nicht erneut gestartet werden: '.$exception->getMessage());

            return;
        }

        $this->log('Fehlgeschlagenen Job erneut gestartet: '.$this->displayName($job), ['action' => 'retry', 'id' => $id]);
        session()->flash('success', 'Job wurde erneut in die Warteschlange gestellt.');
    }

    public function retryAll(): void
    {
        $count = count($this->failer()->ids());

        if ($count === 0) {
            return;
        }

        try {
            Artisan::call('queue:retry', ['id' => ['all']]);
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('failedJobs', 'Jobs konnten nicht erneut gestartet werden: '.$exception->getMessage());

            return;
        }

        $this->log("Alle fehlgeschlagenen Jobs erneut gestartet ({$count})", ['action' => 'retry_all', 'count' => $count]);
        session()->flash('success', "{$count} Jobs wurden erneut in die Warteschlange gestellt.");
    }

    public function forget(string $id): void
    {
        $job = $this->failer()->find($id);

        if (! $job || ! $this->failer()->forget($id)) {
            return;
        }

        $this->expanded = array_values(array_diff($this->expanded, [$id]));
        $this->log('Fehlgeschlagenen Job gelöscht: '.$this->displayName($job), ['action' => 'forget', 'id' => $id]);
    }

    public function flush(): void
    {
        $count = count($this->failer()->ids());

        if ($count === 0) {
            return;
        }

        $this->failer()->flush();
        $this->expanded = [];

        $this->log("Alle fehlgeschlagenen Jobs gelöscht ({$count})", ['action' => 'flush', 'count' => $count]);
        session()->flash('success', "{$count} fehlgeschlagene Jobs gelöscht.");
    }

    private function failer(): FailedJobProviderInterface
    {
        return app('queue.failer');
    }

    private function displayName(object $job): string
    {
        $payload = json_decode((string) ($job->payload ?? ''), true);

        return class_basename((string) ($payload['displayName'] ?? $payload['job'] ?? 'Unbekannter Job'));
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(string $description, array $properties): void
    {
        app(ActivityLogger::class)->log(ActivityLog::FAILED_JOBS_HANDLED, $description, properties: $properties);
    }

    /**
     * @return list<array{id: string, queue: string, name: string, failed_at: ?Carbon, message: string, exception: string, attempts: ?int}>
     */
    private function jobs(): array
    {
        $jobs = [];

        foreach (array_slice($this->failer()->all(), 0, self::LIMIT) as $job) {
            $payload = json_decode((string) ($job->payload ?? ''), true) ?: [];
            $exception = (string) ($job->exception ?? '');

            try {
                $failedAt = $job->failed_at ? Carbon::parse($job->failed_at)->timezone(config('app.timezone')) : null;
            } catch (Throwable) {
                $failedAt = null;
            }

            $jobs[] = [
                'id' => (string) ($job->uuid ?? $job->id),
                'queue' => (string) ($job->queue ?? ''),
                'name' => $this->displayName($job),
                'failed_at' => $failedAt,
                // Erste Zeile der Exception ist die eigentliche Meldung.
                'message' => Str::limit(trim(strtok($exception, "\n") ?: ''), 300),
                // Für die Details: Meldung und die ersten Zeilen des Stacktraces.
                'exception' => implode("\n", array_slice(preg_split('/\r?\n/', $exception), 0, 40)),
                'attempts' => isset($payload['attempts']) ? (int) $payload['attempts'] : null,
            ];
        }

        return $jobs;
    }

    public function render()
    {
        return view('livewire.admin.failed-jobs.index', [
            'jobs' => $this->jobs(),
            'total' => count($this->failer()->ids()),
        ])->layout('components.layouts.app');
    }
}
