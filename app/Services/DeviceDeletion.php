<?php

namespace App\Services;

use App\Enums\DeviceStatus;
use App\Models\ActivityLog;
use App\Models\CardReader;
use App\Models\Device;
use App\Models\MobileSessionCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Geräte löschen und Löschsperre für Stammgeräte.
 *
 * Ein gelöschtes Gerät verschwindet überall und verliert sofort seinen
 * Zugang. Nur sein Name bleibt für alte Zahlungen, Kassenstürze und
 * Berichte gespeichert. Meldet sich dasselbe Handy wieder an, ist es ein
 * neues Gerät und wartet auf Freigabe.
 */
class DeviceDeletion
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function delete(Device $device): void
    {
        DB::transaction(function () use ($device): void {
            $device = Device::query()->lockForUpdate()->findOrFail($device->id);

            if ($device->delete_protected) {
                throw new RuntimeException("„{$device->name}“ hat eine Löschsperre und kann nicht gelöscht werden.");
            }

            CardReader::query()->where('device_id', $device->id)->update(['device_id' => null]);
            MobileSessionCode::query()->where('device_id', $device->id)->delete();

            // Kennungen sind eindeutig: freigeben, damit sich das Gerät neu anmelden kann
            $device->update([
                'uuid' => (string) Str::uuid(),
                'fingerprint' => 'geloescht-'.Str::uuid(),
                'api_token' => null,
                'status' => DeviceStatus::Blocked,
                'training_mode' => false,
            ]);

            $device->delete();

            $this->activityLogger->log(
                ActivityLog::DEVICE_DELETED,
                "Gerät „{$device->name}“ gelöscht",
                $device,
            );
        });
    }

    public function setProtected(Device $device, bool $protected): void
    {
        $device->update(['delete_protected' => $protected]);

        $this->activityLogger->log(
            ActivityLog::DEVICE_PROTECTION_CHANGED,
            $protected
                ? "Löschsperre für Gerät „{$device->name}“ gesetzt"
                : "Löschsperre für Gerät „{$device->name}“ aufgehoben",
            $device,
        );
    }
}
