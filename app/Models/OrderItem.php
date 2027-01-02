<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    /**
     * Preis-Snapshot neben dem Preis: Preisaktion und Rabatt. Wird beim
     * Abspalten einer Teilmenge mitkopiert.
     */
    public const PRICE_SNAPSHOT_FIELDS = [
        'regular_price',
        'price_promotion_id',
        'promotion_name',
        'list_price',
        'discount_percent',
        'discount_reason',
        'discounted_by_device_id',
        'discounted_by_user_id',
        'discounted_at',
        'tax_rate',
    ];

    protected $fillable = [
        'order_id',
        'product_id',
        'club_id',
        'quantity',
        'price',
        'is_deposit',
        'list_price',
        'regular_price',
        'price_promotion_id',
        'promotion_name',
        'discount_percent',
        'discount_reason',
        'discounted_by_device_id',
        'discounted_by_user_id',
        'discounted_at',
        'status',
        'note',
        'paid_at',
        'payment_id',
        'device_id',
        'user_id',
        'production_status',
        'production_completed_quantity',
        'production_printed_quantity',
        'cancelled_quantity',
        'pickup_ticket_id',
        'tax_rate',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
    ];

    protected static function booted(): void
    {
        /*
         * Verein der Position als Snapshot (wie Preis): aus der Kategorie
         * des Produkts, außer er wurde ausdrücklich übergeben (z. B. beim
         * Abspalten einer Teilzahlung).
         */
        static::creating(function (OrderItem $item): void {
            // Trainingskennzeichen der Bestellung übernehmen
            if (! array_key_exists('is_training', $item->getAttributes()) && $item->order_id) {
                $item->is_training = (bool) Order::withoutGlobalScopes()->whereKey($item->order_id)->value('is_training');
            }

            // Pfand-Snapshot: spätere Änderungen am Artikel ändern die Historie nicht
            if (! array_key_exists('is_deposit', $item->getAttributes()) && $item->product_id) {
                $item->is_deposit = (bool) Product::withTrashed()->whereKey($item->product_id)->value('is_deposit');
            }

            // Steuersatz-Snapshot (außer ausdrücklich übergeben, z. B. beim Abspalten)
            if (! array_key_exists('tax_rate', $item->getAttributes()) && $item->product_id) {
                $item->tax_rate = \App\Support\TaxRate::forProductId((int) $item->product_id);
            }

            if (array_key_exists('club_id', $item->getAttributes()) || ! $item->product_id) {
                return;
            }

            $categoryId = Product::withTrashed()->whereKey($item->product_id)->value('product_category_id');

            $item->club_id = $categoryId
                ? Club::normalizeId(ProductCategory::query()->whereKey($categoryId)->value('club_id'))
                : null;
        });
    }

    /** Nur echte Positionen (ohne Trainingsmodus) – für Berichte. */
    public function scopeLive(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where($query->qualifyColumn('is_training'), false);
    }

    public const STATUS_PENDING = 'pending';
    public const STATUS_PREPARED = 'prepared';
    public const STATUS_SERVED = 'served';

    public const PRODUCTION_PENDING = 'pending';

    public const PRODUCTION_PROGRESS = 'in_progress';

    public const PRODUCTION_DONE = 'done';

    public function pickupTicket()
    {
        return $this->belongsTo(PickupTicket::class);
    }

    public function product()
    {
        // Auch gelöschte: alte Bestellungen behalten den Namen
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Gerät, von dem die Position boniert wurde.
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    /**
     * Angemeldeter Benutzer (z. B. Admin über "Kasse öffnen").
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Anzeigename der Herkunft: Gerät, sonst Benutzer, sonst
     * Self Order. Null bei Altdaten ohne Zuordnung.
     */
    public function getOriginLabelAttribute(): ?string
    {
        if ($this->device) {
            return $this->device->name;
        }

        if ($this->user) {
            return $this->user->name;
        }

        if ($this->order?->source === Order::SOURCE_SELF_ORDER) {
            return 'Self Order';
        }

        return null;
    }

    protected function casts(): array {
        return [
            'paid_at' => 'datetime',
            'production_completed_quantity' => 'integer',
            'production_printed_quantity' => 'integer',
            'quantity' => 'integer',
            'cancelled_quantity' => 'integer',
            'cancelled_at' => 'datetime',
            'is_deposit' => 'boolean',
            'is_training' => 'boolean',
            'discount_percent' => 'integer',
            'discounted_at' => 'datetime',
        ];
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'cancelled_by'
        );
    }

    public function getOpenQuantityAttribute(): int
    {
        return max(
            0,
            $this->quantity - $this->cancelled_quantity
        );
    }

    public function getIsFullyCancelledAttribute(): bool
    {
        return $this->cancelled_quantity >= $this->quantity;
    }

    public function cancellations()
    {
        return $this->hasMany(
            OrderItemCancellation::class
        );
    }

    /**
     * Pfandrückgabe (negativer Preis).
     */
    public function getIsDepositReturnAttribute(): bool
    {
        return $this->is_deposit && (float) $this->price < 0;
    }

    /**
     * Gewährter Rabatt dieser Position in € (nicht stornierte Menge).
     */
    public function getDiscountAmountAttribute(): float
    {
        if ($this->list_price === null) {
            return 0.0;
        }

        return round(((float) $this->list_price - (float) $this->price) * $this->open_quantity, 2);
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
