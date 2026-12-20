<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Abholnummer eines Bonier-Vorgangs (fortlaufend je Tag).
 */
class PickupTicket extends Model
{
    public const STATUS_PREPARING = 'preparing';

    public const STATUS_READY = 'ready';

    public const STATUS_COLLECTED = 'collected';

    protected $fillable = [
        'business_date',
        'number',
        'order_id',
        'table_id',
        'status',
        'ready_at',
        'collected_at',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'number' => 'integer',
            'ready_at' => 'datetime',
            'collected_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function scopeToday(Builder $query): Builder
    {
        return $query->whereDate('business_date', today());
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY;
    }
}
