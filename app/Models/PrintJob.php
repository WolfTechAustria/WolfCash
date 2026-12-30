<?php

namespace App\Models;

use App\Services\ProductionBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrintJob extends Model
{
    public const TYPE_PRODUCTION = 'production';

    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_STATIONARY_ORDER = 'stationary_order';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PRINTING = 'printing';

    public const STATUS_PRINTED = 'printed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'order_id',
        'payment_id',
        'printer_id',
        'type',
        'status',
        'payload',
        'printed_at',
        'error_message',
        'production_station_id',
        'production_completed_at',
        'ready_to_print',
        'show_on_monitor',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'ready_to_print' => 'boolean',
            'show_on_monitor' => 'boolean',
            'printed_at' => 'datetime',
            'production_completed_at' => 'datetime',
        ];
    }

    /**
     * Offene Bons, an denen die Küche noch etwas tun muss.
     */
    public function scopeOpenOnMonitor(Builder $query): Builder
    {
        return $query
            ->where('show_on_monitor', true)
            ->whereNull('production_completed_at');
    }

    /*
     * Fehlgeschlagene Sofortdrucke werden nur so lange am Monitor
     * gemeldet – ältere Fehler gehören in die Druckjob-Übersicht.
     */
    public const MONITOR_ALERT_HOURS = 12;

    protected static function booted(): void
    {
        /*
         * Schlägt ein Sofortdruck fehl (oder klappt er beim erneuten
         * Versuch), müssen die Küchenmonitore das sofort sehen.
         */
        static::updated(function (PrintJob $job): void {
            if (
                $job->type === self::TYPE_PRODUCTION
                && $job->wasChanged('status')
                && in_array(self::STATUS_FAILED, [$job->status, $job->getOriginal('status')], true)
            ) {
                ProductionBoard::changed($job->production_station_id);
            }
        });
    }

    /**
     * Sofort zu druckende Produktionsbons, deren Druck fehlgeschlagen
     * ist und die die Küche noch nicht übernommen hat.
     */
    public function scopeFailedImmediatePrint(Builder $query): Builder
    {
        return $query
            ->where('type', self::TYPE_PRODUCTION)
            ->where('show_on_monitor', false)
            ->where('status', self::STATUS_FAILED)
            ->whereNull('production_completed_at')
            ->where('created_at', '>=', now()->subHours(self::MONITOR_ALERT_HOURS));
    }

    /**
     * Vereins-Benutzer sehen Belege, die ihr Verein kassiert hat, und
     * Bons, auf denen nur eigene Positionen stehen.
     */
    public function isVisibleTo(?User $user): bool
    {
        if (! $user?->restrictedClub()) {
            return true;
        }

        if ($this->type === self::TYPE_RECEIPT) {
            return $this->payment !== null && $user->canSeeClub($this->payment->club_id);
        }

        $clubs = $this->order?->items->pluck('club_id', 'id') ?? collect();
        $ids = collect($this->payload['items'] ?? [])->pluck('order_item_id');

        return $ids->isNotEmpty()
            && $ids->every(fn ($id) => $clubs->has($id) && $user->canSeeClub($clubs[$id]));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function productionStation(): BelongsTo
    {
        return $this->belongsTo(
            ProductionStation::class
        );
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(PrintOutput::class);
    }

    public const NOT_PRINTED_PRINTER_MISSING = 'printer_missing';

    public const NOT_PRINTED_SUPPRESSED = 'suppressed';

    /**
     * Warum ein Zahlungsbeleg nie gedruckt wurde: beim Kassieren war kein
     * aktiver Belegdrucker eingerichtet, oder der automatische Belegdruck
     * ist aus. Solche Belege sind nicht "ausstehend" – ohne Nachdruck
     * kommen sie nie aus dem Drucker. Null, sobald es einen Ausdruck gibt.
     */
    public function notPrintedReason(): ?string
    {
        if ($this->type !== self::TYPE_RECEIPT || $this->status !== self::STATUS_PENDING) {
            return null;
        }

        $outputs = $this->relationLoaded('outputs')
            ? $this->outputs->where('type', '!=', PrintOutput::TYPE_CANCELLATION)->isNotEmpty()
            : $this->outputs()->where('type', '!=', PrintOutput::TYPE_CANCELLATION)->exists();

        if ($outputs) {
            return null;
        }

        return match (true) {
            data_get($this->payload, 'automatic_print_failed') !== null => self::NOT_PRINTED_PRINTER_MISSING,
            (bool) data_get($this->payload, 'automatic_print_suppressed') => self::NOT_PRINTED_SUPPRESSED,
            default => null,
        };
    }

    /**
     * Beschriftung für notPrintedReason(): [Etikett, Erklärung].
     *
     * @return array{0: string, 1: string}|null
     */
    public function notPrintedLabel(): ?array
    {
        return match ($this->notPrintedReason()) {
            self::NOT_PRINTED_PRINTER_MISSING => [
                'Kein Drucker',
                'Beim Kassieren war kein aktiver Belegdrucker eingerichtet. Beleg ist gespeichert und kann nachgedruckt werden.',
            ],
            self::NOT_PRINTED_SUPPRESSED => [
                'Nicht gedruckt',
                'Automatischer Belegdruck ist aus. Beleg ist gespeichert und kann bei Bedarf gedruckt werden.',
            ],
            default => null,
        };
    }

    /**
     * Status aus den Einzelausdrucken ableiten.
     *
     * Zahlungsbelege und Produktionsbons mit Auslöser "pro Position"
     * werden nicht über ProcessPrintJob, sondern als PrintOutputs
     * gedruckt. Ohne diesen Abgleich bliebe der Job auf "pending".
     * Stornobons hängen am Originaljob und zählen hier nicht mit.
     */
    public function syncStatusFromOutputs(): void
    {
        $outputs = $this->outputs()
            ->where('type', '!=', PrintOutput::TYPE_CANCELLATION)
            ->get();

        if ($outputs->isEmpty()) {
            return;
        }

        $printed = $outputs->where('status', PrintOutput::STATUS_PRINTED);
        $failed = $outputs->where('status', PrintOutput::STATUS_FAILED);

        $open = $outputs->whereIn('status', [
            PrintOutput::STATUS_PENDING,
            PrintOutput::STATUS_PRINTING,
        ]);

        /*
         * Beleg: ein erfolgreicher Ausdruck genügt, ein später
         * fehlgeschlagener Nachdruck macht ihn nicht ungültig.
         * Produktion: erst wenn alles fertig und gedruckt ist.
         */
        $complete = $this->type === self::TYPE_RECEIPT
            ? $printed->isNotEmpty()
            : $this->production_completed_at !== null
                && $failed->isEmpty()
                && $open->isEmpty();

        if ($complete) {
            $this->update([
                'status' => self::STATUS_PRINTED,
                'printed_at' => $printed->max('printed_at') ?? now(),
                'error_message' => null,
            ]);

            return;
        }

        if ($failed->isNotEmpty()) {
            $this->update([
                'status' => self::STATUS_FAILED,
                'error_message' => $failed->sortByDesc('updated_at')->first()->error_message,
            ]);

            return;
        }

        $this->update([
            'status' => $outputs->contains('status', PrintOutput::STATUS_PRINTING)
                ? self::STATUS_PRINTING
                : self::STATUS_PENDING,
            'error_message' => null,
        ]);
    }
}
