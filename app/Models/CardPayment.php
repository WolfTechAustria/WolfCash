<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardPayment extends Model
{
    public const MODE_SELECTED = 'selected';

    public const MODE_REMAINING = 'remaining';

    /*
     * Kartenzahlung am SumUp-Solo-Terminal (Cloud API).
     */
    public const CHANNEL_READER = 'reader';

    /*
     * Tap to Pay am Handy/Tablet (SumUp-SDK in der App).
     */
    public const CHANNEL_TAP_TO_PAY = 'tap_to_pay';

    /*
     * Am Terminal gestartet, Ergebnis steht noch aus.
     */
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    /*
     * Abgebrochen oder abgelehnt, es wurde nichts abgebucht.
     */
    public const STATUS_CANCELED = 'canceled';

    /*
     * Abgebucht, konnte aber nicht verbucht werden und wurde daher
     * automatisch erstattet.
     */
    public const STATUS_REFUNDED = 'refunded';

    /*
     * Bei SumUp abgebucht, aber weder verbucht noch erstattet –
     * muss manuell geklärt werden (siehe Dashboard).
     */
    public const STATUS_REQUIRES_ATTENTION = 'requires_attention';

    protected $fillable = [
        'order_id',
        'mode',
        'selection',
        'invoice_recipient',
        'amount',
        'tip_amount',
        'terminal_tip',
        'currency',
        'channel',
        'card_reader_id',
        'club_id',
        'foreign_transaction_id',
        'sumup_checkout_id',
        'sumup_client_transaction_id',
        'sumup_transaction_id',
        'sumup_transaction_code',
        'status',
        'payment_id',
        'device_id',
        'user_id',
        'failure_message',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'selection' => 'array',
            'invoice_recipient' => 'array',
            'amount' => 'decimal:2',
            'tip_amount' => 'decimal:2',
            'terminal_tip' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function amountInCents(): int
    {
        return (int) round((float) $this->amount * 100);
    }

    /**
     * Abzubuchender Betrag: offene Positionen plus das in der Kassa
     * eingegebene Trinkgeld (ein Terminal-Trinkgeld kommt dazu).
     */
    public function chargeInCents(): int
    {
        return (int) round(((float) $this->amount + (float) $this->tip_amount) * 100);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isTapToPay(): bool
    {
        return $this->channel === self::CHANNEL_TAP_TO_PAY;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function cardReader(): BelongsTo
    {
        return $this->belongsTo(CardReader::class);
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
