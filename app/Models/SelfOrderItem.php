<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SelfOrderItem extends Model
{
    protected $fillable = [
        'self_order_id',
        'product_id',
        'name',
        'quantity',
        'unit_price',
        'regular_price',
        'price_promotion_id',
        'promotion_name',
        'tax_rate',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'regular_price' => 'decimal:2',
        ];
    }

    public function selfOrder(): BelongsTo
    {
        return $this->belongsTo(SelfOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
