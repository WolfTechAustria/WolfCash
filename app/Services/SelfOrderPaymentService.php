<?php

namespace App\Services;

use App\Models\SelfOrder;
use App\Models\Club;
use App\Models\Setting;
use App\Services\SumUp\SumUpClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Online-Zahlung der Self-Order über den SumUp Hosted Checkout.
 *
 * Der Gast zahlt auf der Zahlungsseite von SumUp und kommt danach
 * auf die Statusseite zurück. Ob bezahlt wurde, fragt der Server
 * immer selbst bei SumUp ab (Statusseite, Webhook, Scheduler).
 */
class SelfOrderPaymentService
{
    public const PROVIDER = 'sumup';

    /*
     * So lange ist die SumUp-Zahlungsseite gültig.
     */
    private const CHECKOUT_VALID_MINUTES = 30;

    public function __construct(
        private readonly SumUpClient $sumUp,
        private readonly SelfOrderSubmissionService $submissionService,
        private readonly StockService $stockService,
    ) {}

    /**
     * Erstellt die SumUp-Zahlungsseite und liefert ihre URL.
     */
    public function createCheckout(SelfOrder $selfOrder): string
    {
        $selfOrder->loadMissing([
            'items',
            'table',
        ]);

        if (
            $selfOrder->status
            !== SelfOrder::STATUS_AWAITING_PAYMENT
        ) {
            throw new RuntimeException(
                'Diese Bestellung kann nicht mehr bezahlt werden.'
            );
        }

        if (
            $selfOrder->expires_at !== null
            && $selfOrder->expires_at->isPast()
        ) {
            throw new RuntimeException(
                'Diese Bestellung ist bereits abgelaufen.'
            );
        }

        if ($selfOrder->items->isEmpty()) {
            throw new RuntimeException(
                'Die Bestellung enthält keine Positionen.'
            );
        }

        /*
         * SumUp braucht absolute URLs. Wegen des Reverse-Proxy-Setups
         * bewusst aus SELF_ORDER_BASE_URL gebaut.
         */
        $baseUrl = rtrim(
            config('self_order.base_url'),
            '/'
        );

        $redirectUrl = $baseUrl.route(
            'self-order.payment.success',
            ['selfOrder' => $selfOrder->id],
            false
        );

        /*
         * Kassierender Verein: am Tisch eingestellt, sonst der für die
         * Self-Order gewählte. Wird festgehalten, damit der Abgleich
         * dasselbe SumUp-Konto fragt. Bei einer eigenen Veranstaltung
         * kassiert der aktive Verein.
         */
        $clubId = Club::collectorId(
            $selfOrder->table?->club_id ?? Setting::selfOrderClubId()
        );

        $selfOrder->update(['club_id' => $clubId]);

        try {
            $checkout = $this->sumUp->forClub($clubId)->createHostedCheckout(
                reference: 'self-order-'.$selfOrder->id.'-'.now()->timestamp,
                amount: (float) $selfOrder->amount,
                currency: $selfOrder->currency,
                description: sprintf(
                    'WolfCash Tisch %s, Self-Order #%d',
                    $selfOrder->table?->number ?? '–',
                    $selfOrder->id
                ),
                redirectUrl: $redirectUrl,
                returnUrl: app(CardPaymentService::class)->webhookUrl(),
                validUntil: now()->addMinutes(self::CHECKOUT_VALID_MINUTES),
            );
        } catch (Throwable $exception) {
            report($exception);

            throw new RuntimeException(
                'Die Zahlung konnte gerade nicht gestartet werden. Bitte erneut versuchen.',
                previous: $exception
            );
        }

        if (empty($checkout['id']) || empty($checkout['hosted_checkout_url'])) {
            throw new RuntimeException(
                'SumUp hat keine Zahlungsseite zurückgegeben.'
            );
        }

        $selfOrder->update([
            'payment_provider' => self::PROVIDER,
            'provider_payment_id' => $checkout['id'],
            'status' => SelfOrder::STATUS_PAYMENT_PROCESSING,
        ]);

        return $checkout['hosted_checkout_url'];
    }

    /**
     * Gleicht die Zahlung mit SumUp ab: bezahlt → an Küche/Bar
     * übermitteln, fehlgeschlagen/abgelaufen → abbrechen und
     * Reservierungen freigeben. Idempotent.
     */
    public function sync(SelfOrder $selfOrder): SelfOrder
    {
        $selfOrder->refresh();

        /*
         * Bezahlt, aber die Übermittlung ist zuvor gescheitert:
         * erneut versuchen.
         */
        if ($selfOrder->status === SelfOrder::STATUS_PAID) {
            $this->submit($selfOrder);

            return $selfOrder->refresh();
        }

        if (
            $selfOrder->status !== SelfOrder::STATUS_PAYMENT_PROCESSING
            || $selfOrder->payment_provider !== self::PROVIDER
            || ! $selfOrder->provider_payment_id
        ) {
            return $selfOrder;
        }

        try {
            $checkout = $this->sumUp->forClub($selfOrder->club_id)->checkout($selfOrder->provider_payment_id);
        } catch (Throwable $exception) {
            report($exception);

            return $selfOrder;
        }

        $status = strtoupper((string) ($checkout['status'] ?? ''));

        if ($status === 'PAID') {
            $this->markPaid($selfOrder, $checkout);
            $this->submit($selfOrder);
        } elseif (in_array($status, ['FAILED', 'EXPIRED'], true)) {
            $this->markCancelled($selfOrder);
        }

        return $selfOrder->refresh();
    }

    /**
     * Für den Scheduler: Zahlungen abgleichen, deren Gast die
     * Statusseite nicht mehr offen hat und deren Webhook fehlt.
     */
    public function syncPending(): int
    {
        $pending = SelfOrder::query()
            ->whereIn('status', [
                SelfOrder::STATUS_PAYMENT_PROCESSING,
                SelfOrder::STATUS_PAID,
            ])
            ->where('payment_provider', self::PROVIDER)
            ->where('updated_at', '<', now()->subMinute())
            ->get();

        foreach ($pending as $selfOrder) {
            $this->sync($selfOrder);
        }

        return $pending->count();
    }

    /**
     * @param  array<string, mixed>  $checkout
     */
    private function markPaid(SelfOrder $selfOrder, array $checkout): void
    {
        $amountMatches =
            (int) round((float) ($checkout['amount'] ?? 0) * 100)
            === (int) round((float) $selfOrder->amount * 100);

        $currencyMatches =
            strtoupper((string) ($checkout['currency'] ?? ''))
            === strtoupper($selfOrder->currency);

        if (! $amountMatches || ! $currencyMatches) {
            Log::critical('SumUp-Checkout passt nicht zur Self-Order.', [
                'self_order_id' => $selfOrder->id,
                'checkout_id' => $checkout['id'] ?? null,
            ]);

            return;
        }

        $transaction = collect($checkout['transactions'] ?? [])
            ->first(fn ($transaction) => strtoupper((string) ($transaction['status'] ?? '')) === 'SUCCESSFUL')
            ?? collect($checkout['transactions'] ?? [])->first();

        $entryMode = strtolower((string) ($transaction['entry_mode'] ?? ''));

        DB::transaction(function () use ($selfOrder, $transaction, $entryMode): void {
            $locked = SelfOrder::query()
                ->whereKey($selfOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SelfOrder::STATUS_PAYMENT_PROCESSING) {
                return;
            }

            $locked->update([
                'status' => SelfOrder::STATUS_PAID,
                'paid_at' => now(),
                'provider_payment_intent_id' => $transaction['id'] ?? null,
                'payment_method_type' => strtolower((string) ($transaction['payment_type'] ?? 'card')) ?: 'card',
                'payment_wallet' => match ($entryMode) {
                    'apple pay' => 'apple_pay',
                    'google pay' => 'google_pay',
                    default => null,
                },
            ]);
        });
    }

    private function markCancelled(SelfOrder $selfOrder): void
    {
        $updated = SelfOrder::query()
            ->whereKey($selfOrder->id)
            ->where('status', SelfOrder::STATUS_PAYMENT_PROCESSING)
            ->update([
                'status' => SelfOrder::STATUS_CANCELLED,
                'updated_at' => now(),
            ]);

        if ($updated) {
            $this->stockService->release(
                StockService::selfOrderHolder($selfOrder)
            );
        }
    }

    private function submit(SelfOrder $selfOrder): void
    {
        $selfOrder->refresh();

        if ($selfOrder->status !== SelfOrder::STATUS_PAID) {
            return;
        }

        try {
            $this->submissionService->submit($selfOrder);
        } catch (Throwable $exception) {
            // Bleibt bezahlt; der nächste Abgleich versucht es erneut.
            report($exception);
        }
    }
}
