<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Verein, der das System nutzt.
 *
 * club_id = NULL bedeutet überall „Standardverein“. Gespeichert wird
 * deshalb nie die ID des Standardvereins, sondern NULL (normalizeId()),
 * und beim Lesen löst resolve() NULL wieder auf den Standardverein auf.
 * Der Standardverein ist fest: nicht löschbar und nicht austauschbar.
 */
class Club extends Model
{
    protected $fillable = [
        'name',
        'short_name',
        'color',
        'email',
        'receipt_title',
        'receipt_intro',
        'is_default',
        'is_active',
        'sort_order',
        'vat_liable',
        'vat_id',
        'address',
        'accounting',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'vat_liable' => 'boolean',
            'sort_order' => 'integer',
            'accounting' => 'array',
        ];
    }

    /*
     * Pro Request/Job zwischengespeichert (scoped Binding, wird vom
     * Queue-Worker und zwischen Tests verworfen); nach Änderungen flush().
     */
    private const CACHE = 'clubs.ordered';

    /**
     * @return Collection<int, Club>
     */
    public static function ordered(): Collection
    {
        $app = app();

        if (! $app->bound(self::CACHE)) {
            $app->scoped(self::CACHE, fn () => static::query()
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get());
        }

        return $app->make(self::CACHE);
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::CACHE);
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::flush());
        static::deleted(fn () => self::flush());
    }

    public static function default(): self
    {
        $default = static::ordered()->firstWhere('is_default', true);

        if ($default) {
            return $default;
        }

        // Sollte durch die Migration nie fehlen, zur Sicherheit anlegen.
        $default = static::query()->create([
            'name' => 'Mein Verein',
            'is_default' => true,
        ]);

        return $default;
    }

    public static function defaultId(): int
    {
        return static::default()->id;
    }

    /**
     * Mehrere Vereine eingerichtet? Erst dann zeigt die Oberfläche
     * Vereinsauswahl, Abschnitte je Verein und die Verrechnung.
     */
    public static function isMulti(): bool
    {
        return static::ordered()->count() > 1;
    }

    /**
     * Vereine, deren Artikel gerade an Kasse und Self Order erscheinen.
     *
     * @return Collection<int, Club>
     */
    public static function active(): Collection
    {
        return static::ordered()->where('is_active', true)->values();
    }

    /**
     * Alle Vereine aktiv? Dann wird die Speisekarte nicht eingeschränkt.
     */
    public static function allActive(): bool
    {
        return static::ordered()->every(fn (self $club) => $club->is_active);
    }

    /**
     * Genau ein Verein aktiv (bei mehreren eingerichteten): eigene
     * Veranstaltung dieses Vereins – er kassiert dann überall.
     */
    public static function single(): ?self
    {
        if (! static::isMulti()) {
            return null;
        }

        $active = static::active();

        return $active->count() === 1 ? $active->first() : null;
    }

    /**
     * Kassierender Verein (gespeicherte Form): bei einer eigenen
     * Veranstaltung der aktive Verein, sonst der eingestellte (Gerät,
     * Tisch, Self-Order-Einstellung).
     */
    public static function collectorId(self|int|string|null $configured): ?int
    {
        return static::normalizeId(static::single() ?? $configured);
    }

    /**
     * Schränkt eine club_id-Spalte (NULL = Standardverein) auf die
     * aktiven Vereine ein. Sind alle aktiv, bleibt die Abfrage unverändert.
     *
     * @param  Builder<Model>|\Illuminate\Database\Query\Builder  $query
     */
    public static function constrainActive($query, string $column = 'club_id')
    {
        if (static::allActive()) {
            return $query;
        }

        $active = static::active();

        if ($active->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($active, $column) {
            $q->whereIn($column, $active->pluck('id')->all());

            if ($active->contains('is_default', true)) {
                $q->orWhereNull($column);
            }
        });
    }

    /**
     * Für die Speicherung: Standardverein → NULL.
     */
    public static function normalizeId(self|int|string|null $club): ?int
    {
        $id = $club instanceof self ? $club->id : (($club === null || $club === '') ? null : (int) $club);

        if ($id === null || $id === static::defaultId()) {
            return null;
        }

        return static::ordered()->contains('id', $id) ? $id : null;
    }

    /**
     * Zum Lesen: NULL → Standardverein.
     */
    public static function resolve(self|int|string|null $club): self
    {
        if ($club instanceof self) {
            return $club;
        }

        $id = ($club === null || $club === '') ? null : (int) $club;

        return ($id !== null ? static::ordered()->firstWhere('id', $id) : null)
            ?? static::default();
    }

    /**
     * Vergleich zweier gespeicherter Werte (NULL = Standardverein).
     */
    public static function resolveId(self|int|string|null $club): int
    {
        return static::resolve($club)->id;
    }

    /**
     * Schränkt eine Spalte auf diesen Verein ein (inkl. NULL beim
     * Standardverein).
     *
     * @param  Builder<Model>|\Illuminate\Database\Query\Builder  $query
     */
    public function constrain($query, string $column = 'club_id')
    {
        if ($this->is_default) {
            return $query->where(fn ($q) => $q->whereNull($column)->orWhere($column, $this->id));
        }

        return $query->where($column, $this->id);
    }

    public function label(): string
    {
        return $this->short_name ?: $this->name;
    }

    public function productGroups(): HasMany
    {
        return $this->hasMany(ProductGroup::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(ProductCategory::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function cardReaders(): HasMany
    {
        return $this->hasMany(CardReader::class);
    }
}
