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
        return view(
            'livewire.self-order.payment-status'
        )->layout(
            'components.layouts.self-order'
        );
    }
}
