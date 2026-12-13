<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Schnittstelle der Admin-Oberfläche zum Update-Hilfsprogramm
 * (/usr/local/bin/wolfcash-update, läuft als root).
 *
 * Austausch ausschließlich über Dateien im Update-Verzeichnis:
 *  - request.json  schreibt die App (Aktion check/install); die
 *                  systemd-Path-Unit startet daraufhin das Hilfsprogramm,
 *                  das die Datei sofort entfernt.
 *  - status.json   schreibt das Hilfsprogramm (Zustand, Versionen,
 *                  ausstehende Änderungen, letzte Meldung).
 *  - update.log    Ausgabe des letzten Laufs.
 */
class UpdateManager
{
    public const ACTION_CHECK = 'check';

    public const ACTION_INSTALL = 'install';

    public const STATE_IDLE = 'idle';

    public const STATE_CHECKING = 'checking';

    public const STATE_INSTALLING = 'installing';

    public const RESULT_UP_TO_DATE = 'up_to_date';

    public const RESULT_UPDATE_AVAILABLE = 'update_available';

    public const RESULT_INSTALLED = 'installed';

    public const RESULT_FAILED = 'failed';

    public function directory(): string
    {
        return rtrim((string) config('updates.directory'), '/\\');
    }

    /*
     * Ist das Hilfsprogramm auf diesem Server eingerichtet?
     */
    public function isAvailable(): bool
    {
        return is_file((string) config('updates.helper'));
    }

    /**
     * @return array{
     *     state: string,
     *     result: ?string,
     *     branch: ?string,
     *     current_version: ?string,
     *     current_ahead: int,
     *     latest_version: ?string,
     *     versions: list<array{version: string, date: ?string, subject: ?string}>,
     *     current: ?array{sha: string, date: ?string, subject: ?string},
     *     remote: ?array{sha: string, date: ?string, subject: ?string},
     *     pending_commits: list<array{sha: string, date: ?string, subject: ?string}>,
     *     checked_at: ?Carbon,
     *     installed_at: ?Carbon,
     *     updated_at: ?Carbon,
     *     message: ?string,
     * }
     */
    public function status(): array
    {
        $raw = $this->readJson('status.json') ?? [];

        $state = in_array($raw['state'] ?? null, [self::STATE_CHECKING, self::STATE_INSTALLING], true)
            ? $raw['state']
            : self::STATE_IDLE;

        $updatedAt = $this->date($raw['updated_at'] ?? null);

        /*
         * Ein Lauf, der seit langem nichts mehr geschrieben hat, ist
         * abgebrochen (Server neu gestartet o. Ä.) — nicht ewig "läuft".
         */
        if ($state !== self::STATE_IDLE && $this->isStale($updatedAt)) {
            $state = self::STATE_IDLE;
        }

        return [
            'state' => $state,
            'result' => $raw['result'] ?? null,
            'branch' => $raw['branch'] ?? null,
            'current_version' => $this->version($raw['current_version'] ?? null),
            'current_ahead' => max(0, (int) ($raw['current_ahead'] ?? 0)),
            'latest_version' => $this->version($raw['latest_version'] ?? null),
            'versions' => $this->versions($raw['versions'] ?? null),
            'current' => $this->commit($raw['current'] ?? null),
            'remote' => $this->commit($raw['remote'] ?? null),
            'pending_commits' => array_values(array_filter(array_map(
                fn ($commit) => $this->commit($commit),
                is_array($raw['pending_commits'] ?? null) ? $raw['pending_commits'] : []
            ))),
            'checked_at' => $this->date($raw['checked_at'] ?? null),
            'installed_at' => $this->date($raw['installed_at'] ?? null),
            'updated_at' => $updatedAt,
            'message' => isset($raw['message']) ? (string) $raw['message'] : null,
        ];
    }

    public function updateAvailable(): bool
    {
        return $this->status()['result'] === self::RESULT_UPDATE_AVAILABLE;
    }

    /**
     * Noch nicht abgeholte Anforderung.
     *
     * @return array{action: string, requested_at: ?Carbon, requested_by: ?string}|null
     */
    public function pendingRequest(): ?array
    {
        $raw = $this->readJson('request.json');

        if ($raw === null) {
            return null;
        }

        $requestedAt = $this->date($raw['requested_at'] ?? null);

        if ($this->isStale($requestedAt)) {
            return null;
        }

        return [
            'action' => (string) ($raw['action'] ?? self::ACTION_CHECK),
            'requested_at' => $requestedAt,
            'requested_by' => isset($raw['requested_by']) ? (string) $raw['requested_by'] : null,
        ];
    }

    public function isBusy(): bool
    {
        return $this->pendingRequest() !== null
            || $this->status()['state'] !== self::STATE_IDLE;
    }

    /*
     * Für die Lade-Overlays auf allen Geräten (ohne Anmeldung abrufbar):
     * nur "läuft noch / fertig", keine Versionen.
     *
     * Ein frisch geschriebenes "update_available" zählt als laufend: Das
     * ist die Lücke zwischen Prüfung und Installation (ältere
     * wolfcash-update-Versionen melden dort kurz "idle"). Ein altes
     * "update_available" (nächtliche Prüfung) dagegen nicht.
     */
    public function isBusyForClients(): bool
    {
        if ($this->isBusy()) {
            return true;
        }

        $status = $this->status();

        return $status['result'] === self::RESULT_UPDATE_AVAILABLE
            && $status['updated_at'] !== null
            && $status['updated_at']->gt(now()->subSeconds(60));
    }

    public function request(string $action, ?string $requestedBy = null): void
    {
        if (! in_array($action, [self::ACTION_CHECK, self::ACTION_INSTALL], true)) {
            throw new RuntimeException('Unbekannte Update-Aktion: '.$action);
        }

        if (! $this->isAvailable()) {
            throw new RuntimeException(
                'Die Update-Funktion ist auf diesem Server nicht eingerichtet.'
            );
        }

        if ($this->isBusy()) {
            throw new RuntimeException(
                'Es läuft bereits eine Update-Prüfung oder -Installation.'
            );
        }

        File::ensureDirectoryExists($this->directory());

        $payload = json_encode([
            'action' => $action,
            'requested_at' => now()->toIso8601String(),
            'requested_by' => $requestedBy,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        /*
         * Erst vollständig schreiben, dann umbenennen: die Path-Unit soll
         * nie eine halb geschriebene Datei sehen.
         */
        $target = $this->path('request.json');
        $temporary = $target.'.tmp';

        if (File::put($temporary, $payload) === false || ! File::move($temporary, $target)) {
            throw new RuntimeException('Update-Anforderung konnte nicht gespeichert werden.');
        }
    }

    /*
     * Letzte Zeilen der Ausgabe des Hilfsprogramms.
     */
    public function logTail(int $lines = 40): string
    {
        $path = $this->path('update.log');

        if (! is_file($path) || ! is_readable($path)) {
            return '';
        }

        $content = (string) file_get_contents($path);

        return implode("\n", array_slice(preg_split('/\r?\n/', rtrim($content)), -$lines));
    }

    private function path(string $file): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.$file;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readJson(string $file): ?array
    {
        $path = $this->path($file);

        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array{sha: string, date: ?string, subject: ?string}|null
     */
    private function commit(mixed $commit): ?array
    {
        if (! is_array($commit) || ! is_string($commit['sha'] ?? null) || $commit['sha'] === '') {
            return null;
        }

        return [
            'sha' => $commit['sha'],
            'date' => isset($commit['date']) ? (string) $commit['date'] : null,
            'subject' => isset($commit['subject']) ? (string) $commit['subject'] : null,
        ];
    }

    private function version(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^v\d+\.\d+\.\d+$/', $value) ? $value : null;
    }

    /**
     * Neuere Versionen als die installierte, aufsteigend.
     *
     * @return list<array{version: string, date: ?string, subject: ?string}>
     */
    private function versions(mixed $value): array
    {
        $result = [];

        foreach (is_array($value) ? $value : [] as $entry) {
            $version = is_array($entry) ? $this->version($entry['version'] ?? null) : null;

            if ($version === null) {
                continue;
            }

            $result[] = [
                'version' => $version,
                'date' => isset($entry['date']) ? (string) $entry['date'] : null,
                'subject' => isset($entry['subject']) && $entry['subject'] !== '' ? (string) $entry['subject'] : null,
            ];
        }

        return $result;
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->timezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    private function isStale(?Carbon $at): bool
    {
        return $at === null
            || $at->lt(now()->subMinutes((int) config('updates.request_timeout_minutes', 30)));
    }
}
