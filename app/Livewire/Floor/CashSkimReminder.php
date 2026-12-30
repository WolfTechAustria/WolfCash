<?php

namespace App\Livewire\Floor;

use App\Http\Middleware\EnsureFloorDevice;
use App\Services\CashCountService;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Popup „Bitte Bargeld abschöpfen“ an den Kassen, sobald laut System
 * mehr Bargeld in der Geldtasche ist als in den Einstellungen erlaubt.
 *
 * Nur ein Hinweis: Gebucht wird die Abschöpfung vom Kassier unter
 * Kassensturz, dann verschwindet das Popup von selbst.
 */
class CashSkimReminder extends Component
{
    /** Pause nach „Später erinnern“. */
    public const SNOOZE_MINUTES = 15;

    #[On('cash-payment-booked')]
    public function refreshReminder(): void
    {
        // Neu rendern genügt
    }

    public function later(): void
    {
        if ($key = $this->holderKey()) {
            Cache::put(CashCountService::snoozeKey($key), true, now()->addMinutes(self::SNOOZE_MINUTES));
        }
    }

    /**
     * Kasse wie beim Kassensturz: Gerät, sonst angemeldeter Benutzer.
     */
    private function holderKey(): ?string
    {
        $device = EnsureFloorDevice::resolveDevice(request());

        // Im Trainingsmodus fließt kein echtes Geld
        if ($device?->training_mode || (! $device && ! auth()->id())) {
            return null;
        }

        return app(CashCountService::class)->key($device?->id, $device ? null : auth()->id());
    }

    public function render()
    {
        $key = $this->holderKey();

        return view('livewire.floor.cash-skim-reminder', [
            'amount' => $key && ! Cache::has(CashCountService::snoozeKey($key))
                ? app(CashCountService::class)->skimDue($key)
                : null,
        ]);
    }
}
