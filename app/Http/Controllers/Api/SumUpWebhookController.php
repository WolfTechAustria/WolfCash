<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CardPayment;
use App\Models\SelfOrder;
use App\Services\CardPaymentService;
use App\Services\SelfOrderPaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Benachrichtigungen von SumUp (return_url).
 *
 * SumUp signiert Webhooks nicht. Der Inhalt dient daher nur als
 * Anstoß: Welche Zahlung betroffen ist, wird ermittelt, ihr Stand
 * aber immer direkt bei SumUp abgefragt.
 */
class SumUpWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        CardPaymentService $cardPaymentService,
        SelfOrderPaymentService $selfOrderPaymentService,
    ): Response {
        /*
         * Solo-Terminal: {event_type, payload: {client_transaction_id, …}}
         */
        $clientTransactionId = $request->input('payload.client_transaction_id');

        if (is_string($clientTransactionId) && $clientTransactionId !== '') {
            $cardPayment = CardPayment::query()
                ->where('sumup_client_transaction_id', $clientTransactionId)
                ->first();

            if ($cardPayment) {
                $cardPaymentService->sync($cardPayment);
            }

            return response()->noContent();
        }

        /*
         * Online-Checkout der Self-Order: {event_type, id}
         */
        $checkoutId = $request->input('id');

        if (is_string($checkoutId) && $checkoutId !== '') {
            $selfOrder = SelfOrder::query()
                ->where('payment_provider', SelfOrderPaymentService::PROVIDER)
                ->where('provider_payment_id', $checkoutId)
                ->first();

            if ($selfOrder) {
                $selfOrderPaymentService->sync($selfOrder);
            }
        }

        return response()->noContent();
    }
}
