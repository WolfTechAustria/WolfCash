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
        'club_id',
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
        /*
         * Ein Gerät kann je Verein ein Terminal haben. Verwendet werden
         * nur Terminals aktiver Vereine; bei mehreren gewinnt das des
         * Vereins, für den das Gerät kassiert.
         */
        $usable = fn () => Club::constrainActive(self::query(), 'club_id');

        if ($device) {
            $assigned = $usable()
                ->where('device_id', $device->id)
                ->get();

            if ($assigned->isNotEmpty()) {
                $collector = Club::resolveId(Club::collectorId($device->club_id));

                return $assigned->first(fn (self $reader) => Club::resolveId($reader->club_id) === $collector)
                    ?? $assigned->first();
            }
        }

        return $usable()->count() === 1
            ? $usable()->first()
            : null;
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
