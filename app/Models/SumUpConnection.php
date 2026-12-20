<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per OAuth verbundenes SumUp-Konto (höchstens eines je Verein). Tokens werden
 * verschlüsselt gespeichert.
 */
class SumUpConnection extends Model
{
    protected $table = 'sumup_connections';

    protected $fillable = [
        'merchant_code',
        'club_id',
        'access_token',
        'refresh_token',
        'access_token_expires_at',
        'scopes',
        'connected_by',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
        ];
    }

    /**
     * Verbindung des Standardvereins.
     */
    public static function current(): ?self
    {
        return static::forClub(null);
    }

    /**
     * Verbindung eines Vereins (gespeicherte ID, NULL = Standardverein).
     */
    public static function forClub(?int $clubId): ?self
    {
        return static::query()
            ->when(
                $clubId === null,
                fn ($query) => $query->whereNull('club_id'),
                fn ($query) => $query->where('club_id', $clubId),
            )
            ->latest('id')
            ->first();
    }

    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
