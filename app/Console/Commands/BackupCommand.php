<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Nächtliche Datensicherung (Scheduler) bzw. manuell per Konsole.
 */
class BackupCommand extends Command
{
    protected $signature = 'wolfcash:backup';

    protected $description = 'Datenbank sichern (storage/app/backups, die letzten '.BackupService::KEEP.' bleiben)';

    public function handle(BackupService $backups, ActivityLogger $logger): int
    {
        try {
            $name = $backups->create();
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Datensicherung fehlgeschlagen: '.$exception->getMessage());

            return self::FAILURE;
        }

        $logger->log(ActivityLog::BACKUP_CREATED, 'Datensicherung erstellt: '.$name, properties: ['name' => $name, 'trigger' => 'schedule']);
        $this->info('Datensicherung erstellt: '.$name);

        return self::SUCCESS;
    }
}
