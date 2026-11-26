<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per OAuth verbundenes SumUp-Konto (höchstens eines). Tokens werden
 * verschlüsselt gespeichert.
 */
class SumUpConnection extends Model
{
    protected $table = 'sumup_connections';

    protected $fillable = [
        'merchant_code',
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

    public static function current(): ?self
    {
        return static::query()->latest('id')->first();
    }

    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }
}
