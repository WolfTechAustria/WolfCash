<?php

namespace App\Livewire\Floor;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\Device;
use App\Models\StaffMessage;
use App\Models\StaffMessageRead;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Popup für Nachrichten aus der Adminoberfläche, eingebunden in die
 * Kopfzeile aller Kassen- und Arbeitsplatzseiten (Layout).
 *
 * Neue Nachrichten kommen per Reverb-Signal („floor“ →
 * „messages.sent“) sofort, sonst spätestens beim nächsten Nachfragen.
 * Ungelesene erscheinen nacheinander, die älteste zuerst.
 */
class StaffMessages extends Component
{
    #[Locked]
    public string $area = StaffMessage::AREA_SERVICE;

    public function mount(string $area = StaffMessage::AREA_SERVICE): void
    {
        $this->area = array_key_exists($area, StaffMessage::areaLabels())
            ? $area
            : StaffMessage::AREA_SERVICE;
    }

    public function markRead(int $messageId): void
    {
        [$device, $user] = $this->recipient();

        if (! $device && ! $user) {
            return;
        }

        $visible = StaffMessage::query()
            ->visibleTo($device, $this->area)
            ->whereKey($messageId)
            ->exists();

        if (! $visible) {
            return;
        }

        StaffMessageRead::query()->firstOrCreate(
            $device
                ? ['staff_message_id' => $messageId, 'device_id' => $device->id]
                : ['staff_message_id' => $messageId, 'user_id' => $user->id],
            ['read_at' => now()],
        );
    }

    /**
     * Gerät der Kasse; nur Benutzer ohne Gerät zählen als Benutzer.
     *
     * @return array{0: ?Device, 1: ?User}
     */
    private function recipient(): array
    {
        $device = EnsureFloorDevice::resolveDevice(request());

        if ($device?->status === DeviceStatus::Approved) {
            return [$device, null];
        }

        $user = Auth::user();

        return [null, $user instanceof User ? $user : null];
    }

    public function render()
    {
        [$device, $user] = $this->recipient();

        $unread = ($device || $user)
            ? StaffMessage::query()
                ->visibleTo($device, $this->area)
                ->unreadBy($device, $user)
                ->with('sender')
                ->oldest()
                ->oldest('id')
                ->get()
            : collect();

        return view('livewire.floor.staff-messages', [
            'message' => $unread->first(),
            'remaining' => max(0, $unread->count() - 1),
        ]);
    }
}
