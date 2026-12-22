<?php

namespace App\Services;

use App\Exceptions\CardPaymentException;
use App\Exceptions\PaymentAmountMismatchException;
use App\Http\Middleware\EnsureFloorDevice;
use App\Models\ActivityLog;
use App\Models\CardPayment;
use App\Models\CardReader;
use App\Models\Club;
use App\Models\Device;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\SumUp\SumUpClient;
use App\Services\SumUp\SumUpOAuth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Kartenzahlung über SumUp, am Solo-Terminal (Cloud API) oder per
 * Tap to Pay am Gerät selbst (SDK in der App, siehe startTapToPay):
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
        private readonly SumUpOAuth $oauth,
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
        float $tip = 0.0,
    ): CardPayment {
        if ($order->is_training) {
            throw new CardPaymentException('Im Trainingsmodus ist keine Kartenzahlung möglich.');
        }

        $device = EnsureFloorDevice::resolveDevice(request());

        $reader = CardReader::forDevice($device);

        if (! $reader) {
            throw new CardPaymentException(
                'Diesem Gerät ist kein Kartenterminal zugeordnet. Bitte im Admin unter „Kartenterminals“ zuordnen oder bar kassieren.'
            );
        }

        $cardPayment = $this->createPending(
            $order,
            $mode,
            $selection,
            $amount,
            $invoiceRecipient,
            $currency,
            CardPayment::CHANNEL_READER,
            $reader,
            $device,
            // Das Terminal ist mit dem SumUp-Konto seines Vereins gekoppelt.
            Club::normalizeId($reader->club_id),
            $tip,
            // Trinkgeld-Auswahl am Terminal nur, wenn nicht schon in der Kassa eingegeben
            Setting::terminalTipsEnabled() && $tip <= 0,
        );

        try {
            $checkout = $this->sumUpFor($cardPayment)->createReaderCheckout(
                $reader->sumup_reader_id,
                $cardPayment->chargeInCents(),
                $currency,
                $cardPayment->foreign_transaction_id,
                sprintf(
                    'WolfCash Tisch %s, Bestellung #%d',
                    $order->table?->number ?? '–',
                    $order->id
                ),
                $this->webhookUrl(),
                $cardPayment->terminal_tip ? Setting::terminalTipRates() : null,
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
     * Tap to Pay: legt die Kartenzahlung an; die App liest danach mit
     * dem SumUp-SDK die Karte ein und übergibt dabei unsere
     * foreign_transaction_id, über die der Server die Transaktion bei
     * SumUp nachschlägt. Der Rest läuft wie beim Terminal über sync().
     *
     * @param  array<int|string, int>  $selection  nur bei MODE_SELECTED
     * @param  array{name: ?string, address: ?string, vat_id: ?string}|null  $invoiceRecipient
     */
    public function startTapToPay(
        Order $order,
        string $mode,
        array $selection,
        float $amount,
        ?array $invoiceRecipient = null,
        string $currency = 'EUR',
        float $tip = 0.0,
    ): CardPayment {
        if ($order->is_training) {
            throw new CardPaymentException('Im Trainingsmodus ist keine Kartenzahlung möglich.');
        }

        $device = EnsureFloorDevice::resolveDevice(request());

        // Tap to Pay bucht auf das SumUp-Konto des kassierenden Vereins
        // (Verein des Geräts bzw. bei eigener Veranstaltung der aktive).
        $clubId = Club::collectorId($device?->club_id);

        if (! $this->sumUp->forClub($clubId)->isConfigured() || ! $this->oauth->forClub($clubId)->isConnected()) {
            throw new CardPaymentException(
                Club::isMulti()
                    ? 'Tap to Pay ist für den Verein „'.Club::resolve($clubId)->name.'“ nicht eingerichtet (Admin → Kartenterminals). Bitte bar kassieren.'
                    : 'Tap to Pay ist am Server nicht eingerichtet (Admin → Kartenterminals). Bitte bar kassieren.'
            );
        }

        return $this->createPending(
            $order,
            $mode,
            $selection,
            $amount,
            $invoiceRecipient,
            $currency,
            CardPayment::CHANNEL_TAP_TO_PAY,
            null,
            $device,
            $clubId,
            $tip,
        );
    }

    /**
     * Ergebnis, das die App nach dem SDK-Ablauf meldet. Nur ein
     * Anstoß: ob bezahlt wurde, entscheidet der Abgleich bei SumUp.
     * Meldet die App Abbruch/Fehler und hat SumUp nichts abgebucht,
     * wird die Zahlung sofort beendet (Positionen bleiben offen).
     */
    public function reportTapToPayResult(
        CardPayment $cardPayment,
        string $outcome,
        ?string $message = null,
        ?string $transactionCode = null,
    ): CardPayment {
        if (! $cardPayment->isTapToPay()) {
            return $cardPayment;
        }

        $transactionCode = trim((string) $transactionCode);

        if ($transactionCode !== '' && ! $cardPayment->sumup_transaction_code) {
            $cardPayment->update([
                'sumup_transaction_code' => mb_substr($transactionCode, 0, 64),
            ]);
        }

        $cardPayment = $this->sync($cardPayment);

        if ($cardPayment->isPending() && in_array($outcome, ['failed', 'canceled'], true)) {
            $message = trim((string) $message);

            $this->markCanceled(
                $cardPayment,
                $message !== ''
                    ? 'Tap to Pay: '.$message
                    : ($outcome === 'canceled'
                        ? 'Zahlung am Handy abgebrochen.'
                        : 'Zahlung am Handy fehlgeschlagen.')
            );
        }

        return $cardPayment->refresh();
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
            $this->markCanceled(
                $cardPayment,
                $cardPayment->isTapToPay()
                    ? 'Zahlung am Handy abgelehnt oder abgebrochen.'
                    : 'Zahlung am Terminal abgelehnt oder abgebrochen.'
            );

            return $cardPayment->refresh();
        }

        /*
         * Tap to Pay: Abbruch meldet die App (reportTapToPayResult),
         * sonst endet die Zahlung über den Ablauf in syncPending().
         */
        if ($cardPayment->isTapToPay()) {
            return $cardPayment;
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
        if (! $cardPayment->isPending()) {
            return;
        }

        /*
         * Tap to Pay lässt sich vom Server nicht abbrechen; die Kasse
         * ist ohnehin erst wieder bedienbar, wenn das SDK geschlossen
         * ist. Wurde doch noch bezahlt, erstattet der Abgleich.
         */
        if ($cardPayment->isTapToPay()) {
            if ($this->sync($cardPayment)->isPending()) {
                $this->markCanceled($cardPayment, 'An der Kasse abgebrochen.');
            }

            return;
        }

        if (! $cardPayment->cardReader) {
            return;
        }

        try {
            $this->sumUpFor($cardPayment)->terminateReaderCheckout(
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
                $this->markCanceled($cardPayment, 'Zeitüberschreitung bei der Kartenzahlung.');
            }
        }

        /*
         * Kurz zuvor abgebrochene Zahlungen nochmals prüfen: wurde die
         * Karte genau beim Abbrechen doch belastet, wird erstattet.
         */
        CardPayment::query()
            ->where('status', CardPayment::STATUS_CANCELED)
            ->whereNull('sumup_transaction_id')
            ->where('created_at', '>=', now()->subMinutes(self::EXPIRES_AFTER_MINUTES + 5))
            ->where(fn ($query) => $query
                ->where('channel', CardPayment::CHANNEL_TAP_TO_PAY)
                ->orWhereNotNull('sumup_client_transaction_id'))
            ->get()
            ->each(fn (CardPayment $cardPayment) => $this->sync($cardPayment));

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
            $tip = (float) $this->tipFromTransaction($cardPayment, $transaction);

            DB::transaction(function () use ($cardPayment, $transactionId, $tip): void {
                $locked = CardPayment::query()
                    ->whereKey($cardPayment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->isPending()) {
                    return;
                }

                $payment = $this->book($locked, $tip);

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
            $this->sumUpFor($cardPayment)->refund($transactionId);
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
        if ($cardPayment->isTapToPay()) {
            return $this->findTapToPayTransaction($cardPayment);
        }

        $query = $cardPayment->sumup_client_transaction_id
            ? ['client_transaction_id' => $cardPayment->sumup_client_transaction_id]
            : ['foreign_transaction_id' => $cardPayment->foreign_transaction_id];

        return $this->sumUpFor($cardPayment)->findTransaction($query);
    }

    /**
     * Primär über unsere foreign_transaction_id. Nur falls SumUp sie
     * (noch) nicht kennt, über den von der App gemeldeten Code – dann
     * muss die Transaktion nachweislich zu dieser Zahlung passen, damit
     * ein Gerät keine fremde Transaktion unterschieben kann.
     *
     * @return array<string, mixed>|null
     */
    private function findTapToPayTransaction(CardPayment $cardPayment): ?array
    {
        $transaction = $this->sumUpFor($cardPayment)->findTransaction([
            'foreign_transaction_id' => $cardPayment->foreign_transaction_id,
        ]);

        if ($transaction !== null || ! $cardPayment->sumup_transaction_code) {
            return $transaction;
        }

        $transaction = $this->sumUpFor($cardPayment)->findTransaction([
            'transaction_code' => $cardPayment->sumup_transaction_code,
        ]);

        if ($transaction === null) {
            return null;
        }

        $foreignId = (string) ($transaction['foreign_transaction_id'] ?? '');

        $timestamp = isset($transaction['timestamp'])
            ? rescue(fn () => Carbon::parse($transaction['timestamp']), null, false)
            : null;

        $usedElsewhere = CardPayment::query()
            ->where('sumup_transaction_id', (string) ($transaction['id'] ?? ''))
            ->whereKeyNot($cardPayment->id)
            ->exists();

        if (
            ($foreignId !== '' && $foreignId !== $cardPayment->foreign_transaction_id)
            || ($timestamp !== null && $timestamp->lt($cardPayment->created_at->copy()->subMinutes(2)))
            || $usedElsewhere
        ) {
            Log::warning('Gemeldeter Tap-to-Pay-Code gehört nicht zu dieser Kartenzahlung.', [
                'card_payment_id' => $cardPayment->id,
                'transaction_code' => $cardPayment->sumup_transaction_code,
            ]);

            return null;
        }

        return $transaction;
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
            return $this->sumUpFor($cardPayment)->readerCheckout(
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
        return $this->tipFromTransaction($cardPayment, $transaction) !== null;
    }

    /**
     * Gesamtes Trinkgeld der Transaktion (Kassa + Terminal), null wenn
     * Betrag oder Währung nicht passen. Ohne Terminal-Trinkgeld muss
     * der Betrag genau stimmen; mit darf er um das am Terminal gewählte
     * Trinkgeld höher sein.
     *
     * @param  array<string, mixed>  $transaction
     */
    private function tipFromTransaction(CardPayment $cardPayment, array $transaction): ?float
    {
        if (strtoupper((string) ($transaction['currency'] ?? '')) !== strtoupper($cardPayment->currency)) {
            return null;
        }

        $charged = (int) round((float) ($transaction['amount'] ?? 0) * 100);
        $expected = $cardPayment->chargeInCents();
        $posTip = (int) round((float) $cardPayment->tip_amount * 100);

        if ($charged === $expected) {
            return $posTip / 100;
        }

        if (! $cardPayment->terminal_tip || $charged < $expected) {
            return null;
        }

        $terminalTip = $charged - $expected;

        // Meldet SumUp das Trinkgeld, muss es zur Differenz passen.
        if (isset($transaction['tip_amount']) && (int) round((float) $transaction['tip_amount'] * 100) !== $terminalTip) {
            return null;
        }

        return ($posTip + $terminalTip) / 100;
    }

    /**
     * @param  array<int|string, int>  $selection
     * @param  array{name: ?string, address: ?string, vat_id: ?string}|null  $invoiceRecipient
     */
    private function createPending(
        Order $order,
        string $mode,
        array $selection,
        float $amount,
        ?array $invoiceRecipient,
        string $currency,
        string $channel,
        ?CardReader $reader,
        ?Device $device,
        ?int $clubId,
        float $tip = 0.0,
        bool $terminalTip = false,
    ): CardPayment {
        $this->abortOpenFor(
            $order,
            'Durch eine neue Kartenzahlung ersetzt.'
        );

        return CardPayment::create([
            'order_id' => $order->id,
            'mode' => $mode,
            'selection' => $mode === CardPayment::MODE_SELECTED
                ? $selection
                : null,
            'invoice_recipient' => $invoiceRecipient,
            'amount' => round($amount, 2),
            'tip_amount' => round(max(0, $tip), 2),
            'terminal_tip' => $terminalTip,
            'currency' => $currency,
            'channel' => $channel,
            'card_reader_id' => $reader?->id,
            'foreign_transaction_id' => (string) Str::uuid(),
            'status' => CardPayment::STATUS_PENDING,
            'device_id' => $device?->id,
            'user_id' => auth()->id(),
            'club_id' => $clubId,
        ]);
    }

    /**
     * SumUp-Konto, über das diese Kartenzahlung läuft.
     */
    private function sumUpFor(CardPayment $cardPayment): SumUpClient
    {
        return $this->sumUp->forClub($cardPayment->club_id);
    }

    private function book(CardPayment $cardPayment, float $tip = 0.0): Payment
    {
        $order = Order::query()->findOrFail($cardPayment->order_id);

        $payment = $cardPayment->mode === CardPayment::MODE_SELECTED
            ? $this->paymentService->paySelection(
                $order,
                $cardPayment->selection ?? [],
                Payment::CARD,
                $cardPayment->invoice_recipient,
                (float) $cardPayment->amount,
                $cardPayment->club_id,
            )
            : $this->paymentService->payRemaining(
                $order,
                Payment::CARD,
                $cardPayment->invoice_recipient,
                (float) $cardPayment->amount,
                $cardPayment->club_id,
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
            // Trinkgeld: zusätzlich abgebucht, kein Umsatz
            'tip_amount' => round($tip, 2),
        ]);

        return $payment;
    }
}
