<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Zeitgesteuerter Preis (z. B. Happy Hour) für ausgewählte Produkte
 * und/oder ganze Kategorien.
 */
class PricePromotion extends Model
{
    public const TYPE_PRICE = 'price';

    public const TYPE_PERCENT = 'percent';

    protected $fillable = [
        'name',
        'club_id',
        'is_active',
        'weekdays',
        'starts_time',
        'ends_time',
        'valid_from',
        'valid_until',
        'type',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'weekdays' => 'array',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'value' => 'decimal:2',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function weekdayLabels(): array
    {
        return [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        $club = $user?->restrictedClub();

        if (! $club) {
            return $query;
        }

        /*
         * Aktionen des Gesamt-Admins stehen beim Standardverein, können
         * aber nur fremde Artikel betreffen.
         */
        return $club->constrain($query)->affecting($club);
    }

    /**
     * Aktionen, die Artikel dieses Vereins betreffen (null = alle).
     */
    public function scopeAffecting(Builder $query, ?Club $club): Builder
    {
        if (! $club) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->whereHas('products', fn (Builder $products) => $products->ofClub($club))
            ->orWhereHas('categories', fn (Builder $categories) => $categories->ofClub($club)));
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProductCategory::class, 'price_promotion_category');
    }

    /**
     * Gilt die Aktion zu diesem Zeitpunkt? Ein Zeitfenster über
     * Mitternacht (z. B. 22:00–02:00) gehört zum Wochentag, an dem es
     * beginnt; Gültig-ab/-bis beziehen sich ebenfalls auf diesen Tag.
     */
    public function isRunningAt(Carbon $at): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $start = substr((string) $this->starts_time, 0, 5);
        $end = substr((string) $this->ends_time, 0, 5);
        $time = $at->format('H:i');

        if ($start < $end) {
            return $time >= $start && $time < $end && $this->appliesOnDay($at);
        }

        // Über Mitternacht oder ganztägig (Start = Ende)
        if ($time >= $start) {
            return $this->appliesOnDay($at);
        }

        return $time < $end && $this->appliesOnDay($at->copy()->subDay());
    }

    private function appliesOnDay(Carbon $day): bool
    {
        if (! in_array($day->isoWeekday(), array_map('intval', $this->weekdays ?? []), true)) {
            return false;
        }

        $date = $day->toDateString();

        return (! $this->valid_from || $date >= $this->valid_from->toDateString())
            && (! $this->valid_until || $date <= $this->valid_until->toDateString());
    }

    /**
     * Läuft nicht mehr: abgelaufen.
     */
    public function isExpired(?Carbon $at = null): bool
    {
        return $this->valid_until !== null && $this->valid_until->lt(($at ?? now())->copy()->startOfDay());
    }

    public function priceFor(float $regular): float
    {
        $price = $this->type === self::TYPE_PERCENT
            ? $regular * (1 - min(100, max(0, (float) $this->value)) / 100)
            : (float) $this->value;

        return round(max(0, min($regular, $price)), 2);
    }

    public function scheduleLabel(): string
    {
        $days = collect($this->weekdays ?? [])->map(fn ($day) => (int) $day)->sort()->values();
        $labels = self::weekdayLabels();

        $dayText = match (true) {
            $days->count() === 7 => 'täglich',
            $days->all() === [1, 2, 3, 4, 5] => 'Mo–Fr',
            $days->all() === [6, 7] => 'Sa, So',
            default => $days->map(fn (int $day) => $labels[$day] ?? '?')->implode(', '),
        };

        $time = substr((string) $this->starts_time, 0, 5) === substr((string) $this->ends_time, 0, 5)
            ? 'ganztägig'
            : substr((string) $this->starts_time, 0, 5).'–'.substr((string) $this->ends_time, 0, 5).' Uhr';

        $period = match (true) {
            $this->valid_from && $this->valid_until => ', '.$this->valid_from->format('d.m.').'–'.$this->valid_until->format('d.m.Y'),
            (bool) $this->valid_from => ', ab '.$this->valid_from->format('d.m.Y'),
            (bool) $this->valid_until => ', bis '.$this->valid_until->format('d.m.Y'),
            default => '',
        };

        return $dayText.' '.$time.$period;
    }

    public function valueLabel(): string
    {
        return $this->type === self::TYPE_PERCENT
            ? '−'.rtrim(rtrim(number_format((float) $this->value, 2, ',', ''), '0'), ',').' %'
            : number_format((float) $this->value, 2, ',', '.').' €';
    }
}
