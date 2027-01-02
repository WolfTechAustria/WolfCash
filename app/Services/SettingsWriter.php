<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Setting;
use Closure;

/**
 * Speichert Einstellungen und protokolliert nur die wirklich
 * geänderten Werte (alt → neu).
 */
class SettingsWriter
{
    public function __construct(
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        $this->track(function () use ($values): void {
            foreach ($values as $key => $value) {
                Setting::putValue($key, $value);
            }
        });
    }

    public function track(Closure $write): void
    {
        $before = Setting::query()->pluck('value', 'key');

        $write();

        $changes = Setting::query()
            ->pluck('value', 'key')
            ->filter(fn (?string $value, string $key) => $before->get($key) !== $value)
            ->map(fn (?string $value, string $key) => [
                'old' => $before->get($key),
                'new' => $value,
            ]);

        if ($changes->isNotEmpty()) {
            $this->logger->log(
                ActivityLog::SETTINGS_UPDATED,
                'Einstellungen geändert: '.$changes->keys()->implode(', '),
                properties: ['changes' => $changes->all()],
            );
        }
    }
}
