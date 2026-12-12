<?php

namespace App\Models;

use App\Printing\RenderedPrint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Bon, der auf einen CloudPRNT-Drucker wartet. Der Drucker holt ihn
 * beim nächsten Abfragen ab (queued → delivered) und bestätigt danach
 * den Druck (printed) oder meldet einen Fehler (failed).
 */
class CloudPrintDocument extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_PRINTED = 'printed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'printer_id',
        'payload',
        'status',
        'job_token',
        'media_type',
        'error_message',
        'delivered_at',
        'printed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'delivered_at' => 'datetime',
            'printed_at' => 'datetime',
        ];
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    /**
     * Wartet noch auf Abholung oder Bestätigung.
     */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_QUEUED, self::STATUS_DELIVERED], true);
    }

    public function document(): RenderedPrint
    {
        return RenderedPrint::fromArray($this->payload);
    }
}
