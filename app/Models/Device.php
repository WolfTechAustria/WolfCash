<?php

namespace App\Models;

use App\Enums\DeviceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Device extends Model
{
    protected $fillable = [
        'uuid',
        'name',
        'club_id',
        'fingerprint',
        'platform',
        'app_version',
        'last_seen_at',
        'approved_at',
        'approved_by',
        'status',
        'api_token',
        'training_mode',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'approved_at' => 'datetime',
        'status' => DeviceStatus::class,
        'training_mode' => 'boolean',

        /*
         * Laravel verschlüsselt den Token in der Datenbank.
         */
        'api_token' => 'encrypted',
    ];

    protected static function booted(): void
    {
        static::creating(function (Device $device): void {
            if (! $device->uuid) {
                $device->uuid = (string) Str::uuid();
            }
        });
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'approved_by'
        );
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
