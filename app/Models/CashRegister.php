<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * RKSV-Registrierkasse eines Vereins (alle Geräte sind Eingabestationen).
 *
 * Ablauf: setup (Zugangsdaten eintragen) → active (Startbeleg signiert)
 * → closed (Schlussbeleg). Je Verein ist höchstens eine Kasse nicht
 * geschlossen; nach dem Schließen kann eine neue angelegt werden.
 */
class CashRegister extends Model
{
    public const STATUS_SETUP = 'setup';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CLOSED = 'closed';

    public const ENV_PRODUCTION = 'production';

    public const ENV_TEST = 'test';

    protected $fillable = [
        'club_id',
        'register_id',
        'status',
        'environment',
        'atrust_username',
        'atrust_password',
        'aes_key',
        'certificate',
        'certificate_chain',
        'certificate_serial',
        'turnover_cents',
        'last_receipt_number',
        'last_jws',
        'started_at',
        'closed_at',
        'failed_since',
        'last_error',
    ];

    protected $hidden = ['atrust_password', 'aes_key'];

    protected function casts(): array
    {
        return [
            'atrust_password' => 'encrypted',
            'aes_key' => 'encrypted',
            'certificate_chain' => 'array',
            'turnover_cents' => 'integer',
            'last_receipt_number' => 'integer',
            'started_at' => 'datetime',
            'closed_at' => 'datetime',
            'failed_since' => 'datetime',
        ];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(RksvReceipt::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isSetup(): bool
    {
        return $this->status === self::STATUS_SETUP;
    }

    /**
     * Aktive Kasse des kassierenden Vereins (NULL = Standardverein) oder
     * null, wenn der Verein RKSV nicht nutzt.
     */
    public static function activeFor(Club|int|null $club): ?self
    {
        return static::query()
            ->where('status', self::STATUS_ACTIVE)
            ->get()
            ->first(fn (self $register) => Club::resolveId($register->club_id) === Club::resolveId($club));
    }

    /**
     * Nicht geschlossene Kasse eines Vereins (in Einrichtung oder aktiv).
     */
    public static function openFor(Club|int|null $club): ?self
    {
        return static::query()
            ->where('status', '!=', self::STATUS_CLOSED)
            ->get()
            ->first(fn (self $register) => Club::resolveId($register->club_id) === Club::resolveId($club));
    }

    public static function anyActive(): bool
    {
        return static::query()->where('status', self::STATUS_ACTIVE)->exists();
    }

    /**
     * AES-Schlüssel Base64-kodiert, so wie er bei FinanzOnline
     * eingetragen wird.
     */
    public function aesKeyBase64(): string
    {
        return base64_encode($this->aesKeyRaw());
    }

    public function aesKeyRaw(): string
    {
        return base64_decode((string) $this->aes_key, true) ?: '';
    }

    public function environmentLabel(): string
    {
        return $this->environment === self::ENV_TEST ? 'A-Trust Testumgebung' : 'A-Trust Produktion';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'In Betrieb',
            self::STATUS_CLOSED => 'Außer Betrieb',
            default => 'In Einrichtung',
        };
    }
}
