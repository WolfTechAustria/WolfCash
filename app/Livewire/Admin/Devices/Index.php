<?php

namespace App\Livewire\Admin\Devices;

use App\Livewire\Concerns\ClubAdminOnly;
use App\Enums\DeviceStatus;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Device;
use App\Services\ActivityLogger;
use App\Services\DeviceApproval;
use App\Services\DeviceDeletion;
use App\Services\MobileSetupLink;
use F9WebLtd\QrCode\Facades\QrCode;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use RuntimeException;

/**
 * Gesamt-Admins verwalten alle Geräte. Vereins-Admins sehen die Geräte
 * ihres Vereins und, solange er kassiert, neu angemeldete Geräte.
 */
class Index extends Component
{
    use ClubAdminOnly;

    public ?int $editingId = null;

    public string $name = '';

    /**
     * @return Builder<Device>
     */
    private function devices(): Builder
    {
        return app(DeviceApproval::class)->visibleTo(auth()->user());
    }

    public function startEditing(int $id): void
    {
        $device = $this->devices()->findOrFail($id);

        $this->editingId = $device->id;
        $this->name = $device->name;

        $this->resetValidation();
    }

    public function cancelEditing(): void
    {
        $this->editingId = null;
        $this->name = '';

        $this->resetValidation();
    }

    public function saveName(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $device = $this->devices()->findOrFail($this->editingId);
        $oldName = $device->name;

        $device->update([
            'name' => $validated['name'],
        ]);

        if ($oldName !== $device->name) {
            app(ActivityLogger::class)->log(
                ActivityLog::DEVICE_RENAMED,
                "Gerät „{$oldName}“ umbenannt in „{$device->name}“",
                $device,
                ['old' => $oldName, 'new' => $device->name],
            );
        }

        $this->cancelEditing();
    }

    public function approve(int $id): void
    {
        $device = $this->devices()->findOrFail($id);

        try {
            app(DeviceApproval::class)->approve($device, auth()->user());
        } catch (RuntimeException $exception) {
            $this->addError('device', $exception->getMessage());
        }
    }

    public function block(int $id): void
    {
        $device = $this->devices()->findOrFail($id);

        $device->update([
            'status' => DeviceStatus::Blocked,
        ]);

        app(ActivityLogger::class)->log(
            ActivityLog::DEVICE_BLOCKED,
            "Gerät „{$device->name}“ gesperrt",
            $device,
        );
    }

    public function delete(int $id, DeviceDeletion $deletion): void
    {
        try {
            $deletion->delete($this->devices()->findOrFail($id));
        } catch (RuntimeException $exception) {
            // ModelNotFoundException ist auch eine RuntimeException
            throw_if($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException, $exception);

            $this->addError('device', $exception->getMessage());

            return;
        }

        if ($this->editingId === $id) {
            $this->cancelEditing();
        }
    }

    /**
     * Löschsperre für Stammgeräte, nur Gesamt-Admins.
     */
    public function toggleProtection(int $id, DeviceDeletion $deletion): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $device = $this->devices()->findOrFail($id);

        $deletion->setProtected($device, ! $device->delete_protected);
    }

    /**
     * Verein, für den dieses Gerät kassiert (Bar, Tap to Pay).
     */
    public function assignClub(int $id, ?string $clubId, ActivityLogger $activityLogger): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $device = $this->devices()->findOrFail($id);

        $device->update(['club_id' => Club::normalizeId($clubId)]);

        $activityLogger->log(
            ActivityLog::SETTINGS_UPDATED,
            "Gerät „{$device->name}“ kassiert für „".Club::resolve($device->club_id)->name.'“',
            $device,
        );
    }

    public function render()
    {
        $setupLink = app(MobileSetupLink::class);

        return view(
            'livewire.admin.devices.index',
            [
                'devices' => $this->devices()->latest()->get(),
                'isAdmin' => auth()->user()->isAdmin(),
                'paused' => auth()->user()->isClubPaused(),
                'clubs' => Club::isMulti() && auth()->user()->isAdmin() ? Club::ordered() : collect(),
                'setupLink' => $setupLink->isAvailable() ? $setupLink : null,
                'setupQr' => $setupLink->isAvailable()
                    ? QrCode::format('svg')->size(200)->margin(1)->generate($setupLink->url())
                    : null,
            ]
        )->layout('components.layouts.app');
    }
}
