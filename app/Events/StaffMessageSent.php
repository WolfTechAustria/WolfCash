<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Live-Signal an Kassen und Arbeitsplätze: es gibt eine neue Nachricht.
 *
 * Bewusst ohne Inhalt: Der Kanal ist öffentlich (auch Gäste-Seiten
 * verbinden sich mit Reverb). Die Geräte holen die Nachricht danach
 * über ihre freigegebene Sitzung (App\Livewire\Floor\StaffMessages),
 * das regelmäßige Nachfragen dort gleicht ausgefallene Signale aus.
 */
class StaffMessageSent implements ShouldBroadcast
{
    use Dispatchable;

    public int $tries = 1;

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }

    public function broadcastOn(): Channel
    {
        return new Channel('floor');
    }

    public function broadcastAs(): string
    {
        return 'messages.sent';
    }

    /**
     * @return array<string, never>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
