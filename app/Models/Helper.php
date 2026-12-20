<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Helfer mit Verpflegungs-Kontingent. Erkannt über Name oder Code
 * (eigene Helferkarte mit QR oder ein vorhandener Backstage-QR-Code).
 */
class Helper extends Model
{
    /* Guthaben in € pro Tag */
    public const ALLOWANCE_AMOUNT = 'amount';

    /* Stückzahl je Produktgruppe pro Tag */
    public const ALLOWANCE_ITEMS = 'items';

    /* Ohne Kontingent, nur getrennt ausgewiesen */
    public const ALLOWANCE_UNLIMITED = 'unlimited';

    protected $fillable = [
        'name',
        'club_id',
        'code',
        'allowance_type',
        'daily_allowance',
        'is_active',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'daily_allowance' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function allowanceLabels(): array
    {
        return [
            self::ALLOWANCE_AMOUNT => 'Guthaben in € pro Tag',
            self::ALLOWANCE_ITEMS => 'Stück je Produktgruppe pro Tag',
            self::ALLOWANCE_UNLIMITED => 'Unbegrenzt',
        ];
    }

    /**
     * Neuer, eindeutiger Code für eine eigene Helferkarte.
     */
    public static function generateCode(): string
    {
        do {
            $code = 'WCH-'.Str::upper(Str::random(8));
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }

    /**
     * Gescannte bzw. eingetippte Codes vergleichbar machen
     * (Scanner hängen gerne Leerzeichen oder Zeilenumbrüche an).
     */
    public static function normalizeCode(?string $code): string
    {
        return trim((string) preg_replace('/[\r\n\t]+/', '', (string) $code));
    }

    public static function findByCode(?string $code): ?self
    {
        $code = self::normalizeCode($code);

        if ($code === '') {
            return null;
        }

        return self::query()->where('code', $code)->first()
            ?? self::query()->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->first();
    }

    /**
     * Helfer, die dieser Benutzer verwalten bzw. sehen darf.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        $club = $user?->restrictedClub();

        return $club ? $club->constrain($query) : $query;
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function allowances(): HasMany
    {
        return $this->hasMany(HelperAllowance::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
