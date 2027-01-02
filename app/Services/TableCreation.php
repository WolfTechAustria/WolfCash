<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Table;

/**
 * Legt Tische und stationäre Kassen an (Admin → Tische und
 * Einrichtungs-Assistent).
 */
class TableCreation
{
    public const MAX_RANGE = 200;

    public function __construct(
        private readonly TableOrderSessionService $sessions,
    ) {}

    public function create(string $number, ?string $name = null, bool $stationary = false): Table
    {
        $table = $this->store($number, $name, $stationary);

        $this->ensureQrCodes();

        return $table;
    }

    /**
     * Tische von–bis; vorhandene Nummern bleiben unverändert.
     *
     * @return array{created: int, skipped: int}
     */
    public function createRange(int $from, int $to): array
    {
        $numbers = array_map('strval', range($from, $to));
        $existing = Table::query()->whereIn('number', $numbers)->pluck('number')->map(fn ($number) => (string) $number)->all();
        $missing = array_diff($numbers, $existing);

        foreach ($missing as $number) {
            $this->store($number, null, false);
        }

        $this->ensureQrCodes();

        return ['created' => count($missing), 'skipped' => count($numbers) - count($missing)];
    }

    private function store(string $number, ?string $name, bool $stationary): Table
    {
        return Table::create([
            'number' => $number,
            'name' => $name,
            'status' => 'free',
            'self_order_enabled' => true,
            'is_stationary' => $stationary,
        ]);
    }

    /**
     * Ist die Selbstbestellung aktiv, bekommt jeder Tisch mit
     * Selbstbestellung sofort einen QR-Code.
     */
    public function ensureQrCodes(): void
    {
        if (Setting::selfOrderingEnabled()) {
            $this->sessions->ensureForSelfOrderTables();
        }
    }
}
