<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Live-Signal an Abholanzeigen und Ausgabe: eine Abholnummer ist
 * neu, abholbereit oder abgeholt. Gequeued wie die übrigen Signale,
 * das Polling der Anzeigen gleicht ohnehin ab.
 */
class PickupBoardChanged implements ShouldBroadcast
{
    use Dispatchable;

    public int $tries = 1;

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }

    public function broadcastOn(): Channel
    {
        return new Channel('pickup');
    }

    public function broadcastAs(): string
    {
        return 'pickup.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
