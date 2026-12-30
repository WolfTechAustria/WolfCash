<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kassensturz eines Kellners (Gerät) bzw. einer Kasse ohne Gerät
 * (Benutzer) für einen Zeitraum: Wechselgeld beim Start, Zählung nach
 * Stückelung am Ende, Soll = Wechselgeld + Bareinnahmen im Zeitraum
 * − Abschöpfungen.
 */
class CashCount extends Model
{
    /**
     * Stückelung in Cent, absteigend.
     */
    public const DENOMINATIONS = [
        50000, 20000, 10000, 5000, 2000, 1000, 500,
        200, 100, 50, 20, 10, 5, 2, 1,
    ];

    protected $fillable = [
        'business_date',
        'device_id',
        'user_id',
        'holder_name',
        'club_id',
        'opening_float',
        'opened_at',
        'opened_by',
        'counted_at',
        'counted_by',
        'denominations',
        'cash_sales',
        'expected_amount',
        'counted_amount',
        'difference',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'opened_at' => 'datetime',
            'counted_at' => 'datetime',
            'denominations' => 'array',
            'opening_float' => 'decimal:2',
            'cash_sales' => 'decimal:2',
            'expected_amount' => 'decimal:2',
            'counted_amount' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    public static function denominationLabel(int $cents): string
    {
        return $cents >= 100
            ? number_format($cents / 100, 0, ',', '.').' €'
            : $cents.' ct';
    }

    /**
     * Summe einer Zählung (Stückelung in Cent => Anzahl) in Euro.
     *
     * @param  array<int|string, int|string|null>  $counts
     */
    public static function sumDenominations(array $counts): float
    {
        $cents = 0;

        foreach (self::DENOMINATIONS as $value) {
            $cents += $value * max(0, (int) ($counts[$value] ?? 0));
        }

        return round($cents / 100, 2);
    }

    public function isCounted(): bool
    {
        return $this->counted_at !== null;
    }

    /** Summe der Abschöpfungen in diesem Zeitraum. */
    public function skimmedAmount(): float
    {
        return round((float) $this->skims->sum('amount'), 2);
    }

    public function skims(): HasMany
    {
        return $this->hasMany(CashSkim::class)->orderBy('id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function openedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function countedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }
}
