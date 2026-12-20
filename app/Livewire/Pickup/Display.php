<?php

namespace App\Livewire\Pickup;

use App\Models\ProductionStation;
use App\Services\PickupService;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Abholanzeige für die Gäste (Bildschirm an der Ausgabe): links
 * „In Arbeit“, rechts „Abholbereit“. Läuft auf einem freigegebenen
 * Gerät (z. B. Küchenmonitor mit Ansicht Abholanzeige).
 */
class Display extends Component
{
    #[Url]
    public ?int $station = null;

    #[On('echo:pickup,.pickup.changed')]
    public function refreshBoard(): void
    {
        // neu rendern
    }

    public function render(PickupService $pickup)
    {
        return view('livewire.pickup.display', [
            ...$pickup->board($this->station),
            'stationName' => $this->station ? ProductionStation::query()->whereKey($this->station)->value('name') : null,
        ])->layout('components.layouts.display');
    }
}
