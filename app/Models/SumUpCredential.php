<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Im Admin gepflegter SumUp-Zugangswert (verschlüsselt gespeichert).
 * Zugriff nur über App\Services\SumUp\SumUpSettings.
 */
class SumUpCredential extends Model
{
    protected $table = 'sumup_credentials';

    protected $fillable = [
        'key',
        'club_id',
        'value',
        'updated_by',
    ];

    protected $hidden = [
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
        ];
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
