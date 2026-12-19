<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Datensicherung der Kassendatenbank.
 *
 * PostgreSQL wird mit pg_dump im Custom-Format gesichert (Wiederherstellen
 * mit pg_restore), SQLite als Kopie der Datenbankdatei. Die Dateien liegen
 * in storage/app/backups; ältere als die letzten KEEP werden gelöscht.
 *
 * Zeitpunkt und Fehler des letzten Laufs stehen in den Einstellungen,
 * bewusst nicht in Setting::keys(): Ein System-Reset vor einer neuen
 * Veranstaltung soll die Sicherungs-Historie nicht verlieren.
 */
class BackupService
{
    public const KEEP = 14;

    public const LAST_SUCCESS_AT = 'backup_last_success_at';

    public const LAST_ERROR = 'backup_last_error';

    public const LAST_ERROR_AT = 'backup_last_error_at';

    /** Erlaubte Dateinamen – schützt Download/Löschen vor Pfadangaben. */
    private const NAME_PATTERN = '/^wolfcash-\d{4}-\d{2}-\d{2}-\d{6}\.(dump|sqlite)$/';

    /**
     * @param  string|null  $connection  Datenbankverbindung (Standard: die der App)
     */
    public function __construct(private ?string $connection = null) {}

    public function directory(): string
    {
        return (string) config('backup.directory', storage_path('app/backups'));
    }

    /**
     * Legt eine neue Sicherung an und gibt den Dateinamen zurück.
     *
     * @throws RuntimeException wenn die Sicherung fehlschlägt
     */
    public function create(): string
    {
        try {
            File::ensureDirectoryExists($this->directory());

            $driver = DB::connection($this->connection)->getDriverName();
            $name = 'wolfcash-'.now()->format('Y-m-d-His').'.'.($driver === 'pgsql' ? 'dump' : 'sqlite');
            $path = $this->directory().DIRECTORY_SEPARATOR.$name;

            match ($driver) {
                'pgsql' => $this->dumpPostgres($path),
                'sqlite' => $this->copySqlite($path),
                default => throw new RuntimeException("Datenbanktyp {$driver} wird nicht unterstützt."),
            };

            if (! is_file($path) || filesize($path) === 0) {
                @unlink($path);

                throw new RuntimeException('Die Sicherungsdatei ist leer.');
            }

            $this->rotate();
        } catch (Throwable $exception) {
            Setting::putValue(self::LAST_ERROR, mb_substr($exception->getMessage(), 0, 500));
            Setting::putValue(self::LAST_ERROR_AT, now()->toIso8601String());

            throw $exception instanceof RuntimeException
                ? $exception
                : new RuntimeException($exception->getMessage(), previous: $exception);
        }

        Setting::putValue(self::LAST_SUCCESS_AT, now()->toIso8601String());
        Setting::putValue(self::LAST_ERROR, null);
        Setting::putValue(self::LAST_ERROR_AT, null);

        return $name;
    }

    /**
     * Vorhandene Sicherungen, neueste zuerst.
     *
     * @return list<array{name: string, size: int, created_at: Carbon}>
     */
    public function all(): array
    {
        if (! is_dir($this->directory())) {
            return [];
        }

        $backups = [];

        foreach (File::files($this->directory()) as $file) {
            if (! preg_match(self::NAME_PATTERN, $file->getFilename())) {
                continue;
            }

            $backups[] = [
                'name' => $file->getFilename(),
                'size' => (int) $file->getSize(),
                'created_at' => Carbon::createFromTimestamp($file->getMTime())->timezone(config('app.timezone')),
            ];
        }

        // Der Dateiname enthält den Zeitpunkt, sortiert also zuverlässiger als mtime.
        usort($backups, fn (array $a, array $b): int => strcmp($b['name'], $a['name']));

        return $backups;
    }

    /**
     * Vollständiger Pfad einer vorhandenen Sicherung.
     *
     * @throws InvalidArgumentException bei ungültigem oder unbekanntem Namen
     */
    public function path(string $name): string
    {
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;

        if (! preg_match(self::NAME_PATTERN, $name) || ! is_file($path)) {
            throw new InvalidArgumentException('Sicherung nicht gefunden.');
        }

        return $path;
    }

    public function delete(string $name): void
    {
        File::delete($this->path($name));
    }

    /**
     * @return array{last_success_at: ?Carbon, last_error: ?string, last_error_at: ?Carbon}
     */
    public function status(): array
    {
        return [
            'last_success_at' => $this->date(Setting::valueOf(self::LAST_SUCCESS_AT)),
            'last_error' => Setting::valueOf(self::LAST_ERROR) ?: null,
            'last_error_at' => $this->date(Setting::valueOf(self::LAST_ERROR_AT)),
        ];
    }

    private function rotate(): void
    {
        foreach (array_slice($this->all(), self::KEEP) as $backup) {
            File::delete($this->directory().DIRECTORY_SEPARATOR.$backup['name']);
        }
    }

    private function dumpPostgres(string $path): void
    {
        $config = DB::connection($this->connection)->getConfig();

        $process = new Process(
            [
                'pg_dump',
                '--format=custom',
                '--no-owner',
                '--host='.($config['host'] ?? '127.0.0.1'),
                '--port='.($config['port'] ?? '5432'),
                '--username='.($config['username'] ?? ''),
                '--file='.$path,
                (string) ($config['database'] ?? ''),
            ],
            env: ['PGPASSWORD' => (string) ($config['password'] ?? '')],
            timeout: 600,
        );

        $process->run();

        if (! $process->isSuccessful()) {
            @unlink($path);

            $error = trim($process->getErrorOutput()) ?: trim($process->getOutput());

            throw new RuntimeException('pg_dump fehlgeschlagen: '.($error !== '' ? $error : 'Exit-Code '.$process->getExitCode()));
        }
    }

    private function copySqlite(string $path): void
    {
        $database = (string) DB::connection($this->connection)->getConfig('database');

        if ($database === ':memory:' || ! is_file($database)) {
            throw new RuntimeException('Die SQLite-Datenbank liegt nicht als Datei vor.');
        }

        if (! @copy($database, $path)) {
            throw new RuntimeException('Die Datenbankdatei konnte nicht kopiert werden.');
        }
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->timezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
