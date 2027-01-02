<?php

namespace App\Livewire\Admin\Setup\Steps;

use App\Enums\DeviceStatus;
use App\Services\DeviceApproval;
use App\Services\MobileSetupLink;
use App\Services\SetupProgress;
use F9WebLtd\QrCode\Facades\QrCode;
use RuntimeException;

/**
 * App verbinden und wartende Geräte freigeben.
 */
class Devices extends Step
{
    protected function key(): string
    {
        return SetupProgress::DEVICES;
    }

    public function approve(int $id, DeviceApproval $approval): void
    {
        $user = auth()->user();
        $device = $approval->visibleTo($user)->findOrFail($id);

        try {
            $approval->approve($device, $user);
        } catch (RuntimeException $exception) {
            $this->addError('device', $exception->getMessage());
        }
    }

    public function render(DeviceApproval $approval, MobileSetupLink $link)
    {
        $user = auth()->user();

        return view('livewire.admin.setup.steps.devices', [
            'pending' => $approval->visibleTo($user)->where('status', DeviceStatus::Pending)->latest()->get(),
            'approved' => $approval->visibleTo($user)->where('status', DeviceStatus::Approved)->orderBy('name')->get(),
            'paused' => $user->isClubPaused(),
            'qr' => $link->isAvailable() ? QrCode::format('svg')->size(180)->margin(1)->generate($link->url()) : null,
            'link' => $link,
        ]);
    }
}
