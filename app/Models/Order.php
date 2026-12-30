<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new \App\Models\Scopes\TrainingScope);

        // Trainingsmodus des bedienenden Geräts als Kennzeichen
        static::creating(function (Order $order): void {
            if (! array_key_exists('is_training', $order->getAttributes())) {
                $order->is_training = \App\Support\Training::active();
            }
        });
    }

    protected $casts = [
        'is_training' => 'boolean',
    ];

    protected $fillable = [
        'table_id',
        'status',
        'total',
        'source',
    ];

    public const SOURCE_POS = 'pos';

    public const SOURCE_SELF_ORDER = 'self_order';

    public const SOURCE_STATIONARY = 'stationary';

    public const STATUS_OPEN = 'open';
    public const STATUS_SENT = 'sent';
    public const STATUS_PAID = 'paid';
    public const STATUS_CANCELLED = 'cancelled';

    public function table()
    {
        return $this->belongsTo(Table::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class)->chaperone();
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function printJobs()
    {
        return $this->hasMany(PrintJob::class);
    }

    /**
     * Lädt den noch unbezahlten Betrag als open_amount mit — gleiche
     * Rechnung wie in closeIfSettled(), aber ohne Abfrage pro Bestellung.
     */
    /** Nur echte Bestellungen (ohne Trainingsmodus) – für Berichte. */
    public function scopeLive(Builder $query): void
    {
        $query->withoutGlobalScope(\App\Models\Scopes\TrainingScope::class)
            ->where($query->qualifyColumn('is_training'), false);
    }

    /**
     * Vereins-Benutzer: nur Bestellungen mit Positionen des eigenen Vereins.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if ($club = $user?->restrictedClub()) {
            $query->whereHas('items', fn ($items) => $club->constrain($items, 'order_items.club_id'));
        }
    }

    /**
     * Geladene Positionen und Zahlungen auf den Verein des Benutzers
     * einschränken (nur für die Anzeige).
     */
    public function limitTo(?User $user): static
    {
        if ($user?->restrictedClub()) {
            foreach (['items', 'payments'] as $relation) {
                $this->setRelation(
                    $relation,
                    $this->getRelation($relation)->filter(fn (Model $row) => $user->canSeeClub($row->club_id))->values()
                );
            }
        }

        return $this;
    }

    /** Verrechenbarer Betrag der geladenen Positionen. */
    public function visibleTotal(): float
    {
        return round($this->items->sum(fn (OrderItem $item) => (float) $item->price * (int) $item->open_quantity), 2);
    }

    /**
     * Bezahlter Betrag. Bei Vereins-Benutzern aus den eigenen Positionen,
     * weil eine gemeinsame Zahlung auch fremde Positionen enthalten kann.
     */
    public function visiblePaid(?User $user): float
    {
        return $user?->restrictedClub()
            ? round($this->items->whereNotNull('paid_at')->sum(fn (OrderItem $item) => (float) $item->price * (int) $item->open_quantity), 2)
            : round((float) $this->payments->sum('amount'), 2);
    }

    public function scopeWithOpenAmount(Builder $query): void
    {
        $query->addSelect([
            'open_amount' => OrderItem::query()
                ->selectRaw('COALESCE(SUM((quantity - cancelled_quantity) * price), 0)')
                ->whereColumn('order_items.order_id', 'orders.id')
                ->whereNull('paid_at'),
        ]);
    }

    public function recalculateTotal(): void
    {
        $total = $this->items()
            ->selectRaw(
                'COALESCE(SUM((quantity - cancelled_quantity) * price), 0) AS total'
            )
            ->value('total');

        $this->update([
            'total' => $total,
        ]);
    }

    /**
     * Schließt die Bestellung, sobald keine unbezahlte Menge mehr offen
     * ist, und gibt den Tisch frei. Anhand der Datenbank statt geladener
     * Daten geprüft und nur unter gesperrtem Tisch aufrufen (siehe
     * Table::lockForBooking), sonst übersehen parallele Kassen einander.
     */
    public function closeIfSettled(): bool
    {
        if ($this->status !== self::STATUS_OPEN) {
            return false;
        }

        /*
         * Offen ist jede unbezahlte, nicht stornierte Menge mit Preis –
         * auch eine Pfandrückgabe (negativer Preis), die noch ausbezahlt
         * bzw. verrechnet werden muss.
         */
        $hasOpenItems = $this->items()
            ->whereNull('paid_at')
            ->whereColumn('quantity', '>', 'cancelled_quantity')
            ->where('price', '<>', 0)
            ->exists();

        if ($hasOpenItems) {
            return false;
        }

        /*
         * Bleibt eine nicht stornierte Menge übrig, wurde abgerechnet
         * (bezahlt, Helfer, Freigetränk); sonst ein vollständiges Storno.
         */
        $settled = $this->payments()->exists()
            || $this->items()->whereColumn('quantity', '>', 'cancelled_quantity')->exists();

        $this->update([
            'status' => $settled
                ? self::STATUS_PAID
                : self::STATUS_CANCELLED,
        ]);

        $this->table()->update([
            'status' => 'free',
        ]);

        return true;
    }

    public function pickupTickets()
    {
        return $this->hasMany(PickupTicket::class);
    }

    /**
     * Abholnummer des letzten Bonierens. OrderService::createOrder setzt
     * die Relation direkt (null = dieses Bonieren hatte keine Nummer);
     * nachgeladen ist es die zuletzt vergebene Nummer der Bestellung.
     */
    public function issuedPickupTicket()
    {
        return $this->hasOne(PickupTicket::class)->latestOfMany();
    }
}
