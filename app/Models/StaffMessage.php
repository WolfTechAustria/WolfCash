<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nachricht aus der Adminoberfläche an die Kassen und Arbeitsplätze.
 *
 * Empfänger: alle, ein Bereich (Service = Kassen/App, Küche/Bar =
 * Arbeitsplatz-Monitore) oder ausgewählte Geräte. Kellner sind an den
 * Kassen nicht als Benutzer angemeldet, daher wird je Gerät zugestellt
 * und bestätigt; nur Benutzer ohne Gerät (Admin „Kasse öffnen“) zählen
 * als Benutzer.
 */
class StaffMessage extends Model
{
    public const AUDIENCE_ALL = 'all';

    public const AUDIENCE_AREA = 'area';

    public const AUDIENCE_DEVICES = 'devices';

    public const AREA_SERVICE = 'service';

    public const AREA_KITCHEN = 'kitchen';

    public const MAX_LENGTH = 500;

    /*
     * Ältere Nachrichten erscheinen nicht mehr als Popup (z. B. am
     * nächsten Tag beim ersten Öffnen der Kasse).
     */
    public const VISIBLE_HOURS = 12;

    protected $fillable = [
        'body',
        'audience',
        'area',
        'sent_by',
    ];

    /**
     * @return array<string, string>
     */
    public static function areaLabels(): array
    {
        return [
            self::AREA_SERVICE => 'Service (Kassen und App)',
            self::AREA_KITCHEN => 'Küche/Bar (Arbeitsplatz-Monitore)',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function devices(): BelongsToMany
    {
        return $this->belongsToMany(Device::class, 'staff_message_devices')->withTrashed();
    }

    public function reads(): HasMany
    {
        return $this->hasMany(StaffMessageRead::class);
    }

    public function audienceLabel(): string
    {
        return match ($this->audience) {
            self::AUDIENCE_ALL => 'Alle',
            self::AUDIENCE_AREA => self::areaLabels()[$this->area] ?? (string) $this->area,
            default => $this->devices->pluck('name')->join(', ') ?: 'Geräte',
        };
    }

    /**
     * Nachrichten, die dieser Empfänger noch sehen soll (ohne Lesestatus).
     *
     * @param  Builder<StaffMessage>  $query
     */
    public function scopeVisibleTo(Builder $query, ?Device $device, string $area): void
    {
        $query
            ->where('created_at', '>=', now()->subHours(self::VISIBLE_HOURS))
            ->where(function (Builder $query) use ($device, $area): void {
                $query
                    ->where('audience', self::AUDIENCE_ALL)
                    ->orWhere(fn (Builder $query) => $query
                        ->where('audience', self::AUDIENCE_AREA)
                        ->where('area', $area));

                if ($device) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('audience', self::AUDIENCE_DEVICES)
                        ->whereHas('devices', fn (Builder $query) => $query->whereKey($device->id)));
                }
            });
    }

    /**
     * @param  Builder<StaffMessage>  $query
     */
    public function scopeUnreadBy(Builder $query, ?Device $device, ?User $user): void
    {
        $query->whereDoesntHave('reads', function (Builder $query) use ($device, $user): void {
            $device
                ? $query->where('device_id', $device->id)
                : $query->where('user_id', $user?->id);
        });
    }
}
