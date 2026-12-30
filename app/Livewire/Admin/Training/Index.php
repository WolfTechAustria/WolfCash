<?php

namespace App\Livewire\Admin\Training;

use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Services\TrainingService;
use Illuminate\Support\Collection;
use App\Models\Club;
use Livewire\Component;

/**
 * Trainingsmodus je Gerät für Kellnerschulungen.
 * Für Admins und Mitarbeiter; Benutzer mit Verein sehen nur die
 * Geräte ihres Vereins.
 */
class Index extends Component
{
    public function toggle(int $deviceId, TrainingService $training): void
    {
        $device = $this->devices()->firstWhere('id', $deviceId);

        abort_unless($device, 404);

        $training->setMode($device, ! $device->training_mode);
    }

    public function purge(TrainingService $training): void
    {
        abort_unless(auth()->user()?->club_id === null, 403);

        $count = $training->purge();

        session()->flash('trainingPurged', $count === 0
            ? 'Es gab keine Trainingsdaten.'
            : "{$count} Trainingsbestellungen gelöscht.");
    }

    /**
     * @return Collection<int, Device>
     */
    private function devices(): Collection
    {
        $user = auth()->user();

        // Ein anderer Verein kassiert: dessen Geräte nicht anfassen
        if ($user?->isClubPaused()) {
            return new Collection;
        }

        // Eigene Veranstaltung: alle Geräte kassieren für diesen Verein
        $all = $user?->restrictedClub() && Club::single()?->is($user->restrictedClub());

        return Device::query()
            ->where('status', DeviceStatus::Approved)
            ->orderBy('name')
            ->get()
            ->filter(fn (Device $device) => $all || ($user?->canSeeClub($device->club_id) ?? false))
            ->values();
    }

    public function render(TrainingService $training)
    {
        return view('livewire.admin.training.index', [
            'devices' => $this->devices(),
            'summary' => $training->summary(),
            'canPurge' => auth()->user()?->club_id === null,
        ])->layout('components.layouts.app');
    }
}
