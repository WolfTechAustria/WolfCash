<?php

namespace App\Console\Commands;

use App\Enums\DeviceStatus;
use App\Models\Device;
use Illuminate\Console\Command;

/**
 * Legt das Gerät für den Kiosk-Browser eines All-in-One-Kassengeräts
 * an (deploy/install.sh --kiosk) und gibt es frei. Wiederholbar: ein
 * vorhandenes Gerät behält seinen Namen, eine Sperre im Admin bleibt
 * bestehen, außer mit --approve.
 */
class KioskDeviceCommand extends Command
{
    protected $signature = 'wolfcash:kiosk-device
        {fingerprint : Geheimer Geräteschlüssel des Kiosk-Browsers}
        {--name=Kasse (Bildschirm) : Anzeigename in der Geräteliste}
        {--approve : Auch ein im Admin gesperrtes Gerät wieder freigeben}';

    protected $description = 'Gerät für den Kiosk-Browser auf dem Kassengerät anlegen und freigeben';

    public function handle(): int
    {
        $fingerprint = (string) $this->argument('fingerprint');

        if (strlen($fingerprint) < 32 || strlen($fingerprint) > 255) {
            $this->error('Der Geräteschlüssel muss 32 bis 255 Zeichen lang sein.');

            return self::FAILURE;
        }

        $device = Device::query()->firstOrNew(['fingerprint' => $fingerprint]);

        if ($device->exists && $device->platform !== 'kiosk') {
            $this->error('Der Schlüssel gehört bereits zu einem anderen Gerät.');

            return self::FAILURE;
        }

        if (! $device->exists) {
            $device->name = (string) $this->option('name');
            $device->platform = 'kiosk';
        }

        if (! $device->exists || $device->status !== DeviceStatus::Blocked || $this->option('approve')) {
            $device->status = DeviceStatus::Approved;
            $device->approved_at ??= now();
        }

        $device->save();

        if ($device->status === DeviceStatus::Blocked) {
            $this->warn("Gerät \"{$device->name}\" ist im Admin gesperrt (mit --approve wieder freigeben).");

            return self::SUCCESS;
        }

        $this->info("Gerät \"{$device->name}\" ist freigegeben.");

        return self::SUCCESS;
    }
}
