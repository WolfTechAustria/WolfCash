<?php

namespace App\Models;

use App\Services\Rksv\Base64Url;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Eintrag im Datenerfassungsprotokoll (DEP). Wird nur angelegt, nie
 * geändert (außer dem Prüfvermerk) und nie gelöscht.
 */
class RksvReceipt extends Model
{
    public const TYPE_STANDARD = 'standard';

    public const TYPE_STORNO = 'storno';

    public const TYPE_START = 'start';

    public const TYPE_MONTHLY = 'monthly';

    public const TYPE_ANNUAL = 'annual';

    public const TYPE_CLOSING = 'closing';

    // Nullbeleg nach einem Ausfall der Signatur (Sammelbeleg)
    public const TYPE_COLLECTIVE = 'collective';

    // Nullbeleg auf Wunsch (z. B. zur Kontrolle)
    public const TYPE_NULL = 'null';

    // Beleg aus dem Trainingsmodus: Umsatzzähler bleibt unverändert
    public const TYPE_TRAINING = 'training';

    public const LABELS = [
        self::TYPE_STANDARD => 'Beleg',
        self::TYPE_STORNO => 'Stornobeleg',
        self::TYPE_START => 'Startbeleg',
        self::TYPE_MONTHLY => 'Monatsbeleg',
        self::TYPE_ANNUAL => 'Jahresbeleg',
        self::TYPE_CLOSING => 'Schlussbeleg',
        self::TYPE_COLLECTIVE => 'Sammelbeleg',
        self::TYPE_NULL => 'Nullbeleg',
        self::TYPE_TRAINING => 'Trainingsbeleg',
    ];

    protected $fillable = [
        'cash_register_id',
        'receipt_number',
        'type',
        'payment_id',
        'storno_of_id',
        'signed_at',
        'amount_normal',
        'amount_reduced_1',
        'amount_reduced_2',
        'amount_zero',
        'amount_special',
        'turnover_cents',
        'jws',
        'signature_failed',
        'checked_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $receipt): void {
            if (array_diff(array_keys($receipt->getDirty()), ['checked_at', 'updated_at']) !== []) {
                throw new LogicException('RKSV-Belege dürfen nicht geändert werden.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('RKSV-Belege dürfen nicht gelöscht werden.');
        });
    }

    protected function casts(): array
    {
        return [
            'receipt_number' => 'integer',
            'signed_at' => 'datetime',
            'amount_normal' => 'decimal:2',
            'amount_reduced_1' => 'decimal:2',
            'amount_reduced_2' => 'decimal:2',
            'amount_zero' => 'decimal:2',
            'amount_special' => 'decimal:2',
            'turnover_cents' => 'integer',
            'signature_failed' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function stornoOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'storno_of_id');
    }

    public function label(): string
    {
        return self::LABELS[$this->type] ?? $this->type;
    }

    public function total(): float
    {
        return round(
            (float) $this->amount_normal + (float) $this->amount_reduced_1 + (float) $this->amount_reduced_2
            + (float) $this->amount_zero + (float) $this->amount_special,
            2
        );
    }

    /**
     * Klartext des Belegs (signierte Nutzdaten), z. B. _R1-AT1_KASSE_...
     */
    public function payloadText(): string
    {
        $parts = explode('.', $this->jws);

        return Base64Url::decode($parts[1] ?? '');
    }

    /**
     * Maschinenlesbarer Code (Inhalt des QR-Codes): Nutzdaten, „_“ und
     * die Signatur in Base64.
     */
    public function machineCode(): string
    {
        $parts = explode('.', $this->jws);

        return $this->payloadText().'_'.base64_encode(Base64Url::decode($parts[2] ?? ''));
    }

    /**
     * Kurzform für Belegdruck und Nachdruck (Snapshot im Belegpayload).
     *
     * @return array<string, mixed>
     */
    public function printData(): array
    {
        $register = $this->cashRegister;

        return [
            'register_id' => $register?->register_id,
            'receipt_number' => $this->receipt_number,
            'type' => $this->type,
            'signed_at' => $this->signed_at?->toIso8601String(),
            'failed' => $this->signature_failed,
            'qr' => $this->machineCode(),
        ];
    }
}
