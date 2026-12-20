<?php

namespace App\Livewire\Production;

use App\Models\PickupTicket;
use App\Models\ProductionStation;
use App\Services\PickupService;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ausgabe: Abholnummern fertig melden und als abgeholt abhaken.
 */
class Pickup extends Component
{
    #[Url]
    public ?int $station = null;

    #[On('echo:pickup,.pickup.changed')]
    public function refreshBoard(): void
    {
        // neu rendern
    }

    public function markReady(int $ticketId, PickupService $pickup): void
    {
        if ($ticket = $this->openTicket($ticketId, PickupTicket::STATUS_PREPARING)) {
            $pickup->markReady($ticket);
        }
    }

    public function markCollected(int $ticketId, PickupService $pickup): void
    {
        if ($ticket = $this->openTicket($ticketId, PickupTicket::STATUS_READY)) {
            $pickup->markCollected($ticket);
        }
    }

    public function undo(int $ticketId, PickupService $pickup): void
    {
        $ticket = PickupTicket::query()->today()
            ->whereIn('status', [PickupTicket::STATUS_READY, PickupTicket::STATUS_COLLECTED])
            ->find($ticketId);

        if ($ticket) {
            $pickup->undo($ticket);
        }
    }

    private function openTicket(int $ticketId, string $status): ?PickupTicket
    {
        return PickupTicket::query()->today()->where('status', $status)->find($ticketId);
    }

    public function render(PickupService $pickup)
    {
        return view('livewire.production.pickup', [
            ...$pickup->board($this->station),
            'collected' => $pickup->recentlyCollected(),
            'stations' => ProductionStation::query()->orderBy('name')->get(['id', 'name']),
        ])->layout('components.layouts.app');
    }
}
