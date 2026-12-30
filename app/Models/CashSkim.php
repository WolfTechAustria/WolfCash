<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Abschöpfung: Bargeld, das ein Kellner während des Betriebs an den
 * Kassier abgibt. Verringert das Soll des laufenden Zeitraums.
 */
class CashSkim extends Model
{
    protected $fillable = [
        'cash_count_id',
        'amount',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function cashCount(): BelongsTo
    {
        return $this->belongsTo(CashCount::class);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
