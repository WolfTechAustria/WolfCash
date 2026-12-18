<?php

namespace App\Livewire\Admin\Updates;

use App\Events\SoftwareUpdateStarted;
use App\Livewire\Concerns\AdminOnly;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\Changelog;
use App\Services\UpdateManager;
use Livewire\Component;
use RuntimeException;

class Index extends Component
{
    use AdminOnly;

    public bool $checkEnabled = true;

    public bool $autoInstall = false;

    public function mount(): void
    {
        $this->checkEnabled = Setting::updateCheckEnabled();
        $this->autoInstall = Setting::updateAutoInstall();
    }

    public function updatedCheckEnabled(bool $value): void
    {
        Setting::putValue(Setting::UPDATE_CHECK_ENABLED, $value);

        /*
         * Ohne nächtliche Prüfung gibt es auch keine automatische
         * Installation – der Schalter wird sichtbar mit ausgeschaltet.
         */
        if (! $value && $this->autoInstall) {
            $this->autoInstall = false;
            Setting::putValue(Setting::UPDATE_AUTO_INSTALL, false);
        }

        $this->logSettings();
    }

    public function updatedAutoInstall(bool $value): void
    {
        if ($value && ! $this->checkEnabled) {
            $this->autoInstall = false;

            return;
        }

        Setting::putValue(Setting::UPDATE_AUTO_INSTALL, $value);

        $this->logSettings();
    }

    public function checkNow(UpdateManager $updates): void
    {
        $this->dispatchRequest($updates, UpdateManager::ACTION_CHECK, 'Update-Prüfung angefordert');
    }

    public function installNow(UpdateManager $updates): void
    {
        if ($this->dispatchRequest($updates, UpdateManager::ACTION_INSTALL, 'Update-Installation angefordert')) {
            // Lade-Overlay starten: die Kasse geht gleich in den Wartungsmodus.
            $this->dispatch('update-install-started');

            // … und auf allen anderen offenen Geräten. Ist Reverb nicht
            // erreichbar, zeigen sie es spätestens bei der ersten 503-Antwort.
            // event() statt broadcast(): broadcast() sendet erst beim
            // Zerstören des Rückgabewerts – außerhalb von rescue().
            rescue(function () {
                event(new SoftwareUpdateStarted);
            }, report: false);
        }
    }

    private function dispatchRequest(UpdateManager $updates, string $action, string $description): bool
    {
        $this->resetErrorBag('update');

        try {
            $updates->request($action, auth()->user()?->name);
        } catch (RuntimeException $exception) {
            $this->addError('update', $exception->getMessage());

            return false;
        }

        app(ActivityLogger::class)->log(
            ActivityLog::UPDATE_REQUESTED,
            $description,
            properties: ['action' => $action],
        );

        return true;
    }

    private function logSettings(): void
    {
        app(ActivityLogger::class)->log(
            ActivityLog::SETTINGS_UPDATED,
            sprintf(
                'Updates: nächtliche Prüfung %s, automatische Installation %s',
                $this->checkEnabled ? 'an' : 'aus',
                $this->autoInstall ? 'an' : 'aus',
            ),
            properties: [
                'update_check_enabled' => $this->checkEnabled,
                'update_auto_install' => $this->autoInstall,
            ],
        );
    }

    public function render(UpdateManager $updates, Changelog $changelog)
    {
        return view('livewire.admin.updates.index', [
            'available' => $updates->isAvailable(),
            'status' => $updates->status(),
            'pendingRequest' => $updates->pendingRequest(),
            'busy' => $updates->isBusy(),
            'log' => $updates->logTail(),
            'changelog' => $changelog->entries(),
        ])->layout('components.layouts.app');
    }
}
