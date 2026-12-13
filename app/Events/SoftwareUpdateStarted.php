<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An alle offenen Seiten (Kassen, Küchenmonitor, App, Kiosk, Gäste):
 * gleich startet eine Update-Installation – Lade-Overlay zeigen
 * (resources/js/update-overlay.js).
 *
 * Sofort gesendet statt gequeued: Die Queue-Worker werden während des
 * Updates neu gestartet, ein gequeuter Versand käme zu spät.
 */
class SoftwareUpdateStarted implements ShouldBroadcastNow
{
    use Dispatchable;

    public function broadcastOn(): Channel
    {
        return new Channel('system');
    }

    public function broadcastAs(): string
    {
        return 'update.started';
    }

    /**
     * @return array<string, never>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
