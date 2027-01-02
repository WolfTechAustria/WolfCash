<?php

namespace App\Services;

use App\Enums\DeviceStatus;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Geräte freigeben (Admin → Geräte und Einrichtungs-Assistent).
 */
class DeviceApproval
{
    public function __construct(
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Gesamt-Admins verwalten alle Geräte. Vereins-Admins sehen die
     * Geräte ihres Vereins und, solange er kassiert, neu angemeldete.
     *
     * @return Builder<Device>
     */
    public function visibleTo(User $user): Builder
    {
        $club = $user->restrictedClub();

        if (! $club) {
            return Device::query();
        }

        return Device::query()->where(function (Builder $query) use ($user, $club): void {
            $query->where(fn (Builder $own) => $club->constrain($own)->where('status', '!=', DeviceStatus::Pending));

            // Neue Geräte gehören noch niemandem
            if (! $user->isClubPaused()) {
                $query->orWhere(fn (Builder $new) => $new
                    ->where('status', DeviceStatus::Pending)
                    ->where(fn (Builder $free) => $free->whereNull('club_id')->orWhere('club_id', $club->id)));
            }
        });
    }

    /**
     * @throws RuntimeException Verein des Benutzers ist pausiert
     */
    public function approve(Device $device, User $user): void
    {
        // Freigegebene Geräte kassieren ohne Anmeldung: nicht beim Fest eines anderen Vereins
        if ($user->isClubPaused()) {
            throw new RuntimeException('Dein Verein ist gerade pausiert. Freigeben geht wieder, sobald er kassiert.');
        }

        $device->update([
            ...($user->isClubAdmin() ? ['club_id' => Club::normalizeId($user->club_id)] : []),
            'status' => DeviceStatus::Approved,
            'approved_at' => now(),
            'approved_by' => $user->id,

            // Token nur erzeugen, wenn noch keiner vorhanden ist.
            'api_token' => $device->api_token ?: Str::random(80),
        ]);

        $this->logger->log(
            ActivityLog::DEVICE_APPROVED,
            "Gerät „{$device->name}“ freigegeben",
            $device,
        );
    }
}
