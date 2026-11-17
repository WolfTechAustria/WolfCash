<?php

namespace App\Services;

use App\Exceptions\CardPaymentException;
use App\Exceptions\PaymentAmountMismatchException;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\ActivityLog;
use App\Models\CardPayment;
use App\Models\CardReader;
use App\Models\Order;
use App\Models\Payment;
use App\Services\SumUp\SumUpClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Kartenzahlung am SumUp-Solo-Terminal (Cloud API):
 *
 * 1. start(): Betrag und Positionen werden serverseitig festgehalten
 *    und der Betrag an das Terminal geschickt.
 * 2. Der Gast zahlt am Terminal. SumUp bucht dabei sofort ab.
 * 3. sync(): Der Server prüft die Transaktion selbst bei SumUp und
 *    verbucht die Positionen. Kann er nicht verbuchen (z. B. weil
 *    Positionen inzwischen bar bezahlt wurden), erstattet er die
 *    Zahlung automatisch.
 *
 * sync() ist idempotent und wird von der Kasse (Polling), vom
 * SumUp-Webhook und vom Scheduler aufgerufen.
 */
class CardPaymentService
{
    /*
     * Nicht abgeschlossene Zahlungen werden danach am Terminal
     * abgebrochen.
     */
    public const EXPIRES_AFTER_MINUTES = 10;

    public function __construct(
        private readonly SumUpClient $sumUp,
        private readonly PaymentService $paymentService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * @param  array<int|string, int>  $selection  nur bei MODE_SELECTED
     * @param  array{name: ?string, address: ?string, vat_id: ?string}|null  $invoiceRecipient
     */
    public function start(
        Order $order,
        string $mode,
        array $selection,
        float $amount,
        ?array $invoiceRecipient = null,
        string $currency = 'EUR',
    ): CardPayment {
        $device = EnsureFloorDevice::resolveDevice(request());

        $reader = CardReader::forDevice($device);

        if (! $reader) {
            throw new CardPaymentException(
                'Diesem Gerät ist kein Kartenterminal zugeordnet. Bitte im Admin unter „Kartenterminals“ zuordnen oder bar kassieren.'
            );
        }

        $this->abortOpenFor(
            $order,
            'Durch eine neue Kartenzahlung ersetzt.'
        );

        $cardPayment = CardPayment::create([
            'order_id' => $order->id,
            'mode' => $mode,
            'selection' => $mode === CardPayment::MODE_SELECTED
                ? $selection
                : null,
            'invoice_recipient' => $invoiceRecipient,
            'amount' => round($amount, 2),
            'currency' => $currency,
            'channel' => CardPayment::CHANNEL_READER,
            'card_reader_id' => $reader->id,
            'foreign_transaction_id' => (string) Str::uuid(),
            'status' => CardPayment::STATUS_PENDING,
            'device_id' => $device?->id,
            'user_id' => auth()->id(),
        ]);

        try {
            $checkout = $this->sumUp->createReaderCheckout(
                $reader->sumup_reader_id,
                $cardPayment->amountInCents(),
                $currency,
                $cardPayment->foreign_transaction_id,
                sprintf(
                    'WolfCash Tisch %s, Bestellung #%d',
                    $order->table?->number ?? '–',
                    $order->id
                ),
                $this->webhookUrl(),
            );
        } catch (Throwable $exception) {
            report($exception);

            $cardPayment->update([
                'status' => CardPayment::STATUS_CANCELED,
                'failure_message' => mb_substr('Terminal nicht erreichbar: '.$exception->getMessage(), 0, 255),
            ]);

            throw new CardPaymentException(
                "Das Kartenterminal „{$reader->name}“ ist nicht erreichbar. Bitte prüfen, ob es eingeschaltet und online ist, oder bar kassieren.",
                previous: $exception
            );
        }

        $cardPayment->update([
            'sumup_checkout_id' => $checkout['checkout_id'],
            'sumup_client_transaction_id' => $checkout['client_transaction_id'],
        ]);

        return $cardPayment;
    }

    /**
     * Gleicht die Kartenzahlung mit SumUp ab und schließt sie ab,
     * sobald das Ergebnis feststeht.
     */
    public function sync(CardPayment $cardPayment): CardPayment
    {
        $cardPayment->refresh();

        if ($cardPayment->status === CardPayment::STATUS_CANCELED) {
            $this->refundIfChargedLate($cardPayment);

            return $cardPayment->refresh();
        }

        if (! $cardPayment->isPending()) {
            return $cardPayment;
        }

        try {
            $transaction = $this->findTransaction($cardPayment);
        } catch (Throwable $exception) {
            // SumUp gerade nicht erreichbar: beim nächsten Abgleich erneut.
            report($exception);

            return $cardPayment;
        }

        $status = strtoupper((string) ($transaction['status'] ?? ''));

        if ($status === 'SUCCESSFUL') {
            $this->completeCharged($cardPayment, $transaction);

            return $cardPayment->refresh();
        }

        if (in_array($status, ['FAILED', 'CANCELLED'], true)) {
            $this->markCanceled($cardPayment, 'Zahlung am Terminal abgelehnt oder abgebrochen.');

            return $cardPayment->refresh();
        }

        /*
         * Noch keine (abgeschlossene) Transaktion: Stand des Checkouts
         * am Terminal prüfen, z. B. abgebrochen bevor eine Karte
         * vorgehalten wurde.
         */
        $readerCheckout = $this->readerCheckout($cardPayment);

        if (in_array($readerCheckout['status'] ?? null, ['failed', 'cancelled'], true)) {
            $this->markCanceled(
                $cardPayment,
                $readerCheckout['status'] === 'cancelled'
                    ? 'Zahlung am Terminal abgebrochen.'
                    : 'Zahlung am Terminal fehlgeschlagen.'
            );
        }

        return $cardPayment->refresh();
    }

    /**
     * Abbrechen aus der Kasse. Das Terminal bricht asynchron ab; das
     * Ergebnis liefert der nächste Abgleich.
     */
    public function cancel(CardPayment $cardPayment): void
    {
        if (! $cardPayment->isPending() || ! $cardPayment->cardReader) {
            return;
        }

        try {
            $this->sumUp->terminateReaderCheckout(
                $cardPayment->cardReader->sumup_reader_id
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Bricht offene Kartenzahlungen dieser Bestellung ab.
     */
    public function abortOpenFor(Order $order, string $reason): void
    {
        CardPayment::query()
            ->where('order_id', $order->id)
            ->where('status', CardPayment::STATUS_PENDING)
            ->get()
            ->each(function (CardPayment $cardPayment) use ($reason): void {
                $this->cancel($cardPayment);

                if ($this->sync($cardPayment)->isPending()) {
                    $this->markCanceled($cardPayment, $reason);
                }
            });
    }

    /**
     * Schließt liegengebliebene Zahlungen ab (Kasse geschlossen,
     * Webhook verloren) bzw. bricht sie nach Ablauf ab.
     */
    public function syncPending(): int
    {
        $pending = CardPayment::query()
            ->where('status', CardPayment::STATUS_PENDING)
            ->where('created_at', '<', now()->subMinute())
            ->get();

        foreach ($pending as $cardPayment) {
            $cardPayment = $this->sync($cardPayment);

            if (
                $cardPayment->isPending()
                && $cardPayment->created_at->lt(now()->subMinutes(self::EXPIRES_AFTER_MINUTES))
            ) {
                $this->cancel($cardPayment);
                $this->markCanceled($cardPayment, 'Zeitüberschreitung am Terminal.');
            }
        }

        return $pending->count();
    }

    /**
     * Öffentliche HTTPS-Adresse für den SumUp-Webhook, sonst null
     * (dann schließen Polling und Scheduler die Zahlung ab).
     */
    public function webhookUrl(): ?string
    {
        $base = rtrim((string) config('services.sumup.webhook_base_url'), '/');

        if (! str_starts_with($base, 'https://')) {
            return null;
        }

        return $base.route('sumup.webhook', absolute: false);
    }

    /**
     * Abgebucht: verbuchen, sonst automatisch erstatten.
     *
     * @param  array<string, mixed>  $transaction
     */
    private function completeCharged(CardPayment $cardPayment, array $transaction): void
    {
        $transactionId = (string) ($transaction['id'] ?? '');

        if (! $this->transactionMatches($cardPayment, $transaction)) {
            Log::warning('SumUp-Transaktion passt nicht zur Kartenzahlung.', [
                'card_payment_id' => $cardPayment->id,
                'transaction_id' => $transactionId,
            ]);

            $this->markRequiresAttention($cardPayment, $transactionId, 'Transaktion passt nicht zur Kartenzahlung (Betrag/Währung).');

            return;
        }

        try {
            DB::transaction(function () use ($cardPayment, $transactionId): void {
                $locked = CardPayment::query()
                    ->whereKey($cardPayment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->isPending()) {
                    return;
                }

                $payment = $this->book($locked);

                $locked->update([
                    'status' => CardPayment::STATUS_COMPLETED,
                    'payment_id' => $payment->id,
                    'sumup_transaction_id' => $transactionId,
                    'completed_at' => now(),
                    'failure_message' => null,
                ]);
            });
        } catch (PaymentAmountMismatchException) {
            $this->refundCharged(
                $cardPayment,
                $transactionId,
                'Die offenen Positionen haben sich während der Kartenzahlung geändert.'
            );
        } catch (Throwable $exception) {
            report($exception);

            $this->refundCharged(
                $cardPayment,
                $transactionId,
                'Verbuchen fehlgeschlagen: '.$exception->getMessage()
            );
        }
    }

    /**
     * Wurde nach einem Abbruch doch noch bezahlt (z. B. Karte genau
     * beim Abbrechen vorgehalten), wird automatisch erstattet.
     */
    private function refundIfChargedLate(CardPayment $cardPayment): void
    {
        if ($cardPayment->sumup_transaction_id) {
            return;
        }

        try {
            $transaction = $this->findTransaction($cardPayment);
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        if (strtoupper((string) ($transaction['status'] ?? '')) !== 'SUCCESSFUL') {
            return;
        }

        $this->refundCharged(
            $cardPayment,
            (string) $transaction['id'],
            'Nach dem Abbruch doch bezahlt.'
        );
    }

    private function refundCharged(CardPayment $cardPayment, string $transactionId, string $reason): void
    {
        try {
            $this->sumUp->refund($transactionId);
        } catch (Throwable $exception) {
            report($exception);

            $this->markRequiresAttention($cardPayment, $transactionId, $reason.' Erstattung fehlgeschlagen.');

            return;
        }

        $cardPayment->update([
            'status' => CardPayment::STATUS_REFUNDED,
            'sumup_transaction_id' => $transactionId,
            'failure_message' => mb_substr($reason.' Der Betrag wurde erstattet.', 0, 255),
        ]);

        $this->activityLogger->log(
            ActivityLog::CARD_PAYMENT_REFUNDED,
            sprintf(
                'Kartenzahlung %s € automatisch erstattet: %s',
                number_format((float) $cardPayment->amount, 2, ',', '.'),
                $reason
            ),
            $cardPayment,
            [
                'order_id' => $cardPayment->order_id,
                'transaction_id' => $transactionId,
            ],
        );
    }

    private function markRequiresAttention(CardPayment $cardPayment, string $transactionId, string $reason): void
    {
        Log::critical('Kartenzahlung bei SumUp abgebucht, aber nicht verbucht.', [
            'card_payment_id' => $cardPayment->id,
            'transaction_id' => $transactionId,
            'amount' => (float) $cardPayment->amount,
            'reason' => $reason,
        ]);

        $cardPayment->update([
            'status' => CardPayment::STATUS_REQUIRES_ATTENTION,
            'sumup_transaction_id' => $transactionId ?: null,
            'failure_message' => mb_substr($reason, 0, 255),
        ]);
    }

    private function markCanceled(CardPayment $cardPayment, string $reason): void
    {
        CardPayment::query()
            ->whereKey($cardPayment->id)
            ->where('status', CardPayment::STATUS_PENDING)
            ->update([
                'status' => CardPayment::STATUS_CANCELED,
                'failure_message' => mb_substr($reason, 0, 255),
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findTransaction(CardPayment $cardPayment): ?array
    {
        $query = $cardPayment->sumup_client_transaction_id
            ? ['client_transaction_id' => $cardPayment->sumup_client_transaction_id]
            : ['foreign_transaction_id' => $cardPayment->foreign_transaction_id];

        return $this->sumUp->findTransaction($query);
    }

    /**
     * @return array<string, mixed>
     */
    private function readerCheckout(CardPayment $cardPayment): array
    {
        if (! $cardPayment->sumup_checkout_id || ! $cardPayment->cardReader) {
            return [];
        }

        try {
            return $this->sumUp->readerCheckout(
                $cardPayment->cardReader->sumup_reader_id,
                $cardPayment->sumup_checkout_id
            );
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $transaction
     */
    private function transactionMatches(CardPayment $cardPayment, array $transaction): bool
    {
        return (int) round((float) ($transaction['amount'] ?? 0) * 100) === $cardPayment->amountInCents()
            && strtoupper((string) ($transaction['currency'] ?? '')) === strtoupper($cardPayment->currency);
    }

    private function book(CardPayment $cardPayment): Payment
    {
        $order = Order::query()->findOrFail($cardPayment->order_id);

        $payment = $cardPayment->mode === CardPayment::MODE_SELECTED
            ? $this->paymentService->paySelection(
                $order,
                $cardPayment->selection ?? [],
                Payment::CARD,
                $cardPayment->invoice_recipient,
                (float) $cardPayment->amount
            )
            : $this->paymentService->payRemaining(
                $order,
                Payment::CARD,
                $cardPayment->invoice_recipient,
                (float) $cardPayment->amount
            );

        if (! $payment) {
            throw new PaymentAmountMismatchException(
                (float) $cardPayment->amount,
                0.0
            );
        }

        /*
         * Über Webhook oder Scheduler verbucht gibt es kein bedienendes
         * Gerät im Request: das beim Start festgehaltene übernehmen.
         */
        $payment->update([
            'device_id' => $payment->device_id ?? $cardPayment->device_id,
            'user_id' => $payment->user_id ?? $cardPayment->user_id,
        ]);

        return $payment;
    }
}
