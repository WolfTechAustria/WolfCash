<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    public const CASH = 'cash';

    public const CARD = 'card';

    public const VOUCHER = 'voucher';

    public const INVOICE = 'invoice';

    public const HOUSE = 'house';

    /*
     * Helfer-Verpflegung: kein Geld, verbraucht das Kontingent des Helfers.
     */
    public const HELPER = 'helper';

    /*
     * Zahlungsarten, bei denen tatsächlich Geld beim kassierenden
     * Verein ankommt (Kassenlade, SumUp-Konto, offene Rechnung). Nur
     * diese fließen in die Verrechnung zwischen Vereinen ein.
     */
    public const MONEY_METHODS = [self::CASH, self::CARD, self::INVOICE];

    /**
     * Kassierender Verein einer neuen Zahlung (gespeichert, d. h. NULL
     * = Standardverein). false = vom bedienenden Gerät übernehmen; bei
     * einer eigenen Veranstaltung (nur ein Verein aktiv) kassiert dieser.
     */
    public static function collectingClubId(int|false|null $clubId, ?int $deviceId): ?int
    {
        if ($clubId !== false) {
            return Club::normalizeId($clubId);
        }

        if ($deviceId === null) {
            return Club::collectorId(null);
        }

        return Club::collectorId(Device::query()->whereKey($deviceId)->value('club_id'));
    }

    public static function methodLabel(?string $method): string
    {
        return match ($method) {
            self::CASH => 'Barzahlung',
            self::CARD => 'Kartenzahlung',
            self::VOUCHER => 'Bon/Gutschein',
            self::INVOICE => 'Rechnung',
            self::HOUSE => 'Auf Haus',
            self::HELPER => 'Helfer',
            default => (string) ($method ?? 'Unbekannt'),
        };
    }

    protected $fillable = [
        'order_id',
        'amount',
        'tip_amount',
        'payment_method',
        'club_id',
        'device_id',
        'user_id',
        'helper_id',
        'invoice_recipient_name',
        'invoice_recipient_address',
        'invoice_recipient_vat_id',
    ];

    protected static function booted(): void
    {
        // Trainingskennzeichen der Bestellung übernehmen
        static::creating(function (Payment $payment): void {
            if (! array_key_exists('is_training', $payment->getAttributes()) && $payment->order_id) {
                $payment->is_training = (bool) Order::withoutGlobalScopes()->whereKey($payment->order_id)->value('is_training');
            }
        });
    }

    /** Nur echte Zahlungen (ohne Trainingsmodus) – für Berichte. */
    public function scopeLive(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where($query->qualifyColumn('is_training'), false);
    }

    protected function casts(): array
    {
        return [
            'is_training' => 'boolean',
            'amount' => 'decimal:2',
            'tip_amount' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Helper::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function cancellations(): HasMany
    {
        return $this->hasMany(
            OrderItemCancellation::class
        );
    }

    public function receiptPrintJob(): HasOne
    {
        return $this->hasOne(
            PrintJob::class
        )->where(
            'type',
            PrintJob::TYPE_RECEIPT
        );
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
