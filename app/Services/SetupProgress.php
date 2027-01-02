<?php

namespace App\Services;

use App\Enums\DeviceStatus;
use App\Models\Club;
use App\Models\Device;
use App\Models\Printer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductionStation;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fortschritt des Einrichtungs-Assistenten auf der Übersicht.
 *
 * Was sich aus den Daten ablesen lässt (Drucker, Produkte, …), wird dort
 * abgelesen. Gespeichert wird nur, was die Daten nicht verraten:
 * bestätigte und nicht benötigte Schritte sowie die ausgeblendete Karte,
 * getrennt für den Gesamt-Admin und jeden Verein.
 */
class SetupProgress
{
    public const RECEIPT = 'belegkopf';

    public const FEATURES = 'funktionen';

    public const PRINTERS = 'drucker';

    public const PRINTING = 'druck';

    public const STATIONS = 'arbeitsplaetze';

    public const MENU = 'speisekarte';

    public const TABLES = 'tische';

    public const DEVICES = 'geraete';

    /** Zusammenfassung, zählt nicht zum Fortschritt. */
    public const FINISH = 'fertig';

    public const DONE = 'done';

    public const SKIPPED = 'skipped';

    public const OPEN = 'open';

    private const LABELS = [
        self::RECEIPT => 'Belegkopf & Logo',
        self::FEATURES => 'Funktionen & Zahlung',
        self::PRINTERS => 'Drucker',
        self::PRINTING => 'Druck',
        self::STATIONS => 'Arbeitsplätze',
        self::MENU => 'Speisekarte',
        self::TABLES => 'Tische & Kassen',
        self::DEVICES => 'Geräte',
    ];

    private const CLUB_STEPS = [self::RECEIPT, self::MENU, self::DEVICES];

    /** Nur durch „Weiter“ erledigt, aus den Daten nicht erkennbar. */
    private const CONFIRMED_STEPS = [self::FEATURES, self::PRINTING];

    /**
     * @return array<string, string> Schlüssel => Beschriftung
     */
    public function steps(User $user): array
    {
        if ($user->isAdmin()) {
            return self::LABELS;
        }

        return [
            ...array_intersect_key(self::LABELS, array_flip(self::CLUB_STEPS)),
            self::RECEIPT => 'Belegkopf',
        ];
    }

    /**
     * @return array<string, string> Schlüssel => done|skipped|open
     */
    public function states(User $user): array
    {
        $marks = $this->stored($user)['steps'] ?? [];
        $states = [];

        foreach (array_keys($this->steps($user)) as $step) {
            $states[$step] = match (true) {
                $this->isDone($step, $user, $marks) => self::DONE,
                ($marks[$step] ?? null) === self::SKIPPED => self::SKIPPED,
                default => self::OPEN,
            };
        }

        return $states;
    }

    public function firstOpen(User $user): string
    {
        $open = array_search(self::OPEN, $this->states($user), true);

        return $open === false ? self::FINISH : $open;
    }

    public function confirm(string $step, User $user): void
    {
        if (in_array($step, self::CONFIRMED_STEPS, true)) {
            $this->mark($step, self::DONE, $user);
        }
    }

    public function skip(string $step, User $user): void
    {
        $this->mark($step, self::SKIPPED, $user);
    }

    public function hide(User $user): void
    {
        $this->store($user, [...$this->stored($user), 'hidden' => true]);
    }

    public function isHidden(User $user): bool
    {
        return (bool) ($this->stored($user)['hidden'] ?? false);
    }

    /**
     * Kategorien mit verkauften Artikeln, denen Steuersatz oder
     * Arbeitsplatz fehlt (ohne Arbeitsplatz wird nichts gedruckt).
     *
     * @return Builder<ProductCategory>
     */
    public function incompleteCategories(?Club $club): Builder
    {
        $active = fn (Builder $products) => $products->where('is_active', true);

        return ProductCategory::query()
            ->ofClub($club)
            ->whereHas('products', $active)
            ->where(fn (Builder $missing) => $missing
                ->whereNull('tax_rate')
                ->when($this->needsStations(), fn (Builder $query) => $query->orWhere(fn (Builder $station) => $station
                    ->whereNull('production_station_id')
                    ->whereHas('products', fn (Builder $products) => $active($products)
                        ->where('print_mode', '!=', Product::PRINT_NONE)))));
    }

    /** Arbeitsplätze vom Gesamt-Admin als nicht benötigt markiert? */
    public function needsStations(): bool
    {
        return ($this->all()['all']['steps'][self::STATIONS] ?? null) !== self::SKIPPED
            || ProductionStation::query()->exists();
    }

    /**
     * Verein, dessen eigener Belegkopf gedruckt wird, oder null für den
     * aus den Einstellungen (siehe PrintOutputRenderer).
     */
    public function receiptClub(User $user): ?Club
    {
        if ($club = $user->restrictedClub()) {
            return $club;
        }

        $default = Club::default();

        return ! Club::isMulti() && (filled($default->receipt_title) || filled($default->receipt_intro))
            ? $default
            : null;
    }

    /**
     * @param  array<string, string>  $marks
     */
    private function isDone(string $step, User $user, array $marks): bool
    {
        $club = $user->restrictedClub();

        return match ($step) {
            self::RECEIPT => filled(($receiptClub = $this->receiptClub($user))
                ? $receiptClub->receipt_title
                : Setting::receiptTitle())
                // mehrere Vereine: erledigt auch, wenn jeder seinen eigenen hat
                || (! $receiptClub && Club::ordered()->every(fn (Club $one) => filled($one->receipt_title))),
            self::PRINTERS => Printer::query()->where('is_active', true)->exists(),
            self::STATIONS => ProductionStation::query()->exists(),
            self::MENU => Product::query()->ofClub($club)->where('is_active', true)->exists()
                && ! $this->incompleteCategories($club)->exists(),
            self::TABLES => Table::query()->exists(),
            self::DEVICES => Device::query()
                ->where('status', DeviceStatus::Approved)
                ->when($club, fn (Builder $query) => $club->constrain($query))
                ->exists(),
            default => ($marks[$step] ?? null) === self::DONE,
        };
    }

    private function mark(string $step, string $state, User $user): void
    {
        if (! array_key_exists($step, $this->steps($user))) {
            return;
        }

        $stored = $this->stored($user);
        $stored['steps'][$step] = $state;

        $this->store($user, $stored);
    }

    private function scope(User $user): string
    {
        $club = $user->restrictedClub();

        return $club ? 'club:'.$club->id : 'all';
    }

    /**
     * @return array{steps?: array<string, string>, hidden?: bool}
     */
    private function stored(User $user): array
    {
        return $this->all()[$this->scope($user)] ?? [];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function store(User $user, array $state): void
    {
        Setting::putValue(Setting::SETUP_PROGRESS, json_encode([
            ...$this->all(),
            $this->scope($user) => $state,
        ]));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function all(): array
    {
        $stored = json_decode((string) Setting::valueOf(Setting::SETUP_PROGRESS, ''), true);

        return is_array($stored) ? $stored : [];
    }
}
