<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gekoppeltes SumUp-Solo-Terminal (Cloud API).
 */
class CardReader extends Model
{
    protected $fillable = [
        'sumup_reader_id',
        'name',
        'serial_number',
        'model',
        'device_id',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * Terminal für das bedienende Gerät: das zugeordnete, sonst –
     * wenn es nur eines gibt – dieses eine.
     */
    public static function forDevice(?Device $device): ?self
    {
        if ($device) {
            $assigned = self::query()
                ->where('device_id', $device->id)
                ->first();

            if ($assigned) {
                return $assigned;
            }
        }

        return self::query()->count() === 1
            ? self::query()->first()
            : null;
    }
}
