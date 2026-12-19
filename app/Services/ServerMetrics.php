<?php

namespace App\Services;

use App\Models\Printer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Liest Auslastung und Zustand des Kassenservers aus.
 *
 * CPU, RAM und Uptime kommen aus /proc und stehen daher nur auf
 * Linux (Live-Server) zur Verfügung; lokal unter Windows liefern
 * diese Werte null und das Dashboard zeigt "nicht verfügbar".
 */
class ServerMetrics
{
    /** Cache-Schlüssel der Lebenszeichen (Unix-Zeitstempel). */
    public const SCHEDULER_HEARTBEAT = 'heartbeat:scheduler';

    public const WORKER_HEARTBEAT = 'heartbeat:worker';

    /** Ab diesem Alter (Sekunden) gilt ein Lebenszeichen als ausgeblieben. */
    public const SCHEDULER_MAX_AGE = 180;

    public const WORKER_MAX_AGE = 120;

    /** Sicherung älter als das: Warnung. */
    public const BACKUP_MAX_AGE_HOURS = 26;

    /** Ergebnis der Drucker-Erreichbarkeit so lange zwischenspeichern. */
    public const PRINTER_CACHE_SECONDS = 60;

    public function collect(): array
    {
        return [
            'hostname' => gethostname() ?: '—',
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'uptime_seconds' => $this->uptime(),
            'cpu' => $this->cpu(),
            'memory' => $this->memory(),
            'disk' => $this->disk(),
            'database' => $this->database(),
            'queue' => $this->queue(),
            'reverb' => $this->reverb(),
            'scheduler' => $this->heartbeat(self::SCHEDULER_HEARTBEAT),
            'worker' => $this->heartbeat(self::WORKER_HEARTBEAT),
            'printers' => $this->printers(),
            'backup' => $this->backup(),
            'code' => $this->code(),
            'update' => $this->update(),
        ];
    }

    /**
     * Alter des letzten Lebenszeichens in Sekunden (null = noch nie).
     *
     * @return array{age_seconds: ?int}
     */
    private function heartbeat(string $key): array
    {
        try {
            $timestamp = Cache::get($key);
        } catch (Throwable $exception) {
            report($exception);
            $timestamp = null;
        }

        return [
            'age_seconds' => is_numeric($timestamp) ? max(0, time() - (int) $timestamp) : null,
        ];
    }

    /**
     * Erreichbarkeit der aktiven Drucker: Netzwerkdrucker per TCP-Verbindung
     * auf IP:Port, Cloud-Drucker über ihre letzte Abfrage.
     *
     * @return array{total: int, reachable: int, offline: list<string>}|null
     */
    private function printers(): ?array
    {
        try {
            $printers = Printer::query()->where('is_active', true)->orderBy('name')->get();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        if ($printers->isEmpty()) {
            return null;
        }

        $offline = [];

        foreach ($printers as $printer) {
            if (! $this->printerReachable($printer)) {
                $offline[] = $printer->name;
            }
        }

        return [
            'total' => $printers->count(),
            'reachable' => $printers->count() - count($offline),
            'offline' => $offline,
        ];
    }

    private function printerReachable(Printer $printer): bool
    {
        if ($printer->isCloud()) {
            return $printer->isCloudOnline();
        }

        $host = trim((string) $printer->ip_address);
        $port = (int) ($printer->port ?: 9100);

        if ($host === '') {
            return false;
        }

        return Cache::remember(
            "printer-reachable:{$printer->id}:{$host}:{$port}",
            self::PRINTER_CACHE_SECONDS,
            function () use ($host, $port): bool {
                $socket = @fsockopen($host, $port, $errno, $errstr, 0.5);

                if ($socket) {
                    fclose($socket);
                }

                return (bool) $socket;
            }
        );
    }

    /**
     * @return array{last_success_at: ?\Illuminate\Support\Carbon, last_error: ?string, last_error_at: ?\Illuminate\Support\Carbon, count: int}|null
     */
    private function backup(): ?array
    {
        try {
            $backups = app(BackupService::class);

            return [...$backups->status(), 'count' => count($backups->all())];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Läuft PHP-FPM noch mit altem Code? Mit opcache.validate_timestamps=0
     * (Live-Server) werden geänderte Dateien erst nach einem Reload von
     * PHP-FPM bzw. opcache_reset() gelesen.
     *
     * @return array{stale: int}|null null = nicht prüfbar (kein OPcache, CLI …)
     */
    private function code(): ?array
    {
        if (! function_exists('opcache_get_status')) {
            return null;
        }

        $status = @opcache_get_status(true);

        if (! is_array($status) || empty($status['opcache_enabled'])) {
            return null;
        }

        return [
            'stale' => self::staleScripts($status['scripts'] ?? [], base_path()),
        ];
    }

    /**
     * Anzahl zwischengespeicherter Skripte der App, deren Datei seither
     * geändert wurde.
     *
     * @param  array<string, array{timestamp?: int}>  $scripts  aus opcache_get_status(true)['scripts']
     */
    public static function staleScripts(array $scripts, string $basePath): int
    {
        $base = rtrim(str_replace('\\', '/', $basePath), '/').'/';
        $stale = 0;

        foreach ($scripts as $path => $info) {
            $normalized = str_replace('\\', '/', (string) $path);

            // Kompilierte Blade-Views wechseln ihren Namen statt sich zu ändern.
            if (! str_starts_with($normalized, $base) || str_starts_with($normalized, $base.'storage/')) {
                continue;
            }

            $cachedAt = (int) ($info['timestamp'] ?? 0);

            if ($cachedAt === 0) {
                continue;
            }

            $mtime = @filemtime((string) $path);

            if ($mtime !== false && $mtime > $cachedAt) {
                $stale++;
            }
        }

        return $stale;
    }

    /**
     * @return array{available: bool, current: ?string, latest: ?string}|null null = Update-Automatik nicht eingerichtet
     */
    private function update(): ?array
    {
        try {
            $updates = app(UpdateManager::class);

            if (! $updates->isAvailable()) {
                return null;
            }

            $status = $updates->status();

            return [
                'available' => $status['result'] === UpdateManager::RESULT_UPDATE_AVAILABLE,
                'current' => $status['current_version'],
                'latest' => $status['latest_version'],
            ];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    private function cpu(): ?array
    {
        if (! function_exists('sys_getloadavg')) {
            return null;
        }

        $load = @sys_getloadavg();

        if (! is_array($load)) {
            return null;
        }

        $cores = $this->cpuCores();

        return [
            'cores' => $cores,
            'load_1' => round($load[0], 2),
            'load_5' => round($load[1], 2),
            'load_15' => round($load[2], 2),
            'percent' => min(100, round($load[0] / max(1, $cores) * 100)),
        ];
    }

    private function cpuCores(): int
    {
        $cpuinfo = @file_get_contents('/proc/cpuinfo');

        if (is_string($cpuinfo)) {
            $count = preg_match_all('/^processor\s*:/m', $cpuinfo);

            if ($count > 0) {
                return $count;
            }
        }

        return 1;
    }

    private function memory(): ?array
    {
        $meminfo = @file_get_contents('/proc/meminfo');

        if (! is_string($meminfo)) {
            return null;
        }

        preg_match_all('/^(\w+):\s+(\d+)\s*kB/m', $meminfo, $matches);

        $values = array_combine($matches[1], $matches[2]);

        $total = (int) ($values['MemTotal'] ?? 0) * 1024;
        $available = (int) ($values['MemAvailable'] ?? $values['MemFree'] ?? 0) * 1024;

        if ($total === 0) {
            return null;
        }

        $used = $total - $available;

        return [
            'total' => $total,
            'used' => $used,
            'percent' => round($used / $total * 100),
        ];
    }

    private function disk(): ?array
    {
        $total = @disk_total_space(base_path());
        $free = @disk_free_space(base_path());

        if (! $total || $free === false) {
            return null;
        }

        $used = $total - $free;

        return [
            'total' => $total,
            'used' => $used,
            'percent' => round($used / $total * 100),
        ];
    }

    private function uptime(): ?int
    {
        $uptime = @file_get_contents('/proc/uptime');

        return is_string($uptime)
            ? (int) explode(' ', $uptime)[0]
            : null;
    }

    private function database(): array
    {
        $start = microtime(true);

        try {
            DB::select('select 1');

            $latency = round((microtime(true) - $start) * 1000, 1);

            $size = DB::getDriverName() === 'pgsql'
                ? (int) DB::scalar('select pg_database_size(current_database())')
                : null;

            return [
                'ok' => true,
                'driver' => DB::getDriverName(),
                'latency_ms' => $latency,
                'size' => $size,
            ];
        } catch (Throwable $exception) {
            report($exception);

            return [
                'ok' => false,
                'driver' => DB::getDriverName(),
                'latency_ms' => null,
                'size' => null,
            ];
        }
    }

    private function queue(): array
    {
        $pending = null;
        $failed = null;
        $oldestSeconds = null;

        try {
            if (config('queue.default') === 'database' && Schema::hasTable('jobs')) {
                $pending = DB::table('jobs')->count();

                $oldest = DB::table('jobs')->min('created_at');

                $oldestSeconds = $oldest
                    ? max(0, time() - (int) $oldest)
                    : null;
            }

            if (Schema::hasTable('failed_jobs')) {
                $failed = DB::table('failed_jobs')->count();
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return [
            'driver' => config('queue.default'),
            'pending' => $pending,
            'failed' => $failed,
            'oldest_seconds' => $oldestSeconds,
        ];
    }

    /**
     * Prüft, ob der Reverb-Server (WebSockets für Live-Updates)
     * auf seinem serverseitigen Host/Port Verbindungen annimmt.
     */
    private function reverb(): ?array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }

        $host = config('broadcasting.connections.reverb.options.host') ?: '127.0.0.1';
        $port = (int) (config('broadcasting.connections.reverb.options.port') ?: 8080);

        $socket = @fsockopen($host, $port, $errno, $errstr, 0.5);

        if ($socket) {
            fclose($socket);
        }

        return [
            'ok' => (bool) $socket,
            'host' => $host,
            'port' => $port,
        ];
    }
}
