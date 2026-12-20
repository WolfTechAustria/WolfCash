<?php

namespace App\Livewire\SelfOrder;

use App\Models\SelfOrder;
use App\Services\SelfOrderPaymentService;
use Livewire\Component;

class PaymentStatus extends Component
{
    public SelfOrder $selfOrder;

    public function mount(
        SelfOrder $selfOrder,
        SelfOrderPaymentService $paymentService
    ): void {
        /*
         * Rückkehr von der SumUp-Zahlungsseite: Stand sofort bei
         * SumUp abfragen statt auf den Webhook zu warten.
         */
        $this->selfOrder = $paymentService->sync($selfOrder);
    }

    public function refreshStatus(
        SelfOrderPaymentService $paymentService
    ): void {
        $this->selfOrder = $paymentService->sync($this->selfOrder);
    }

    public function render()
    {
        /*
         * Abholnummer (Tisch mit Schalter „Abholnummer“): bleibt sichtbar
         * und zeigt live, wann die Bestellung abholbereit ist.
         */
        $pickupTicket = $this->selfOrder->order_id
            ? \App\Models\PickupTicket::query()->where('order_id', $this->selfOrder->order_id)->latest('id')->first()
            : null;

        return view(
            'livewire.self-order.payment-status',
            ['pickupTicket' => $pickupTicket]
        )->layout(
            'components.layouts.self-order'
        );
    }
}
