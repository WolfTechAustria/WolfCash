<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;

/**
 * Liefert dem Update-Hilfsprogramm (wolfcash-update, root) die im Admin
 * gewählten Update-Einstellungen in maschinenlesbarer Form.
 */
class UpdateSettingsCommand extends Command
{
    protected $signature = 'wolfcash:update-settings';

    protected $description = 'Update-Einstellungen aus dem Admin ausgeben (für wolfcash-update)';

    public function handle(): int
    {
        $this->line('check_enabled='.(Setting::updateCheckEnabled() ? '1' : '0'));
        $this->line('auto_install='.(Setting::updateAutoInstall() ? '1' : '0'));

        return self::SUCCESS;
    }
}
