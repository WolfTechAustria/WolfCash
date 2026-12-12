<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Printer extends Model
{
    /*
     * Anschlussart:
     *   network:   Der Server sendet ESC/POS per TCP an IP:Port
     *              (Server und Drucker im selben Netz).
     *   cloudprnt: Star CloudPRNT – der Drucker fragt selbst per HTTPS
     *              beim Server nach neuen Bons (Server z. B. in der Cloud).
     *   epson_sdp: Epson Server Direct Print – dasselbe Prinzip für
     *              Epson-Drucker mit ePOS (ePOS-Print-XML).
     */
    public const CONNECTION_NETWORK = 'network';

    public const CONNECTION_CLOUDPRNT = 'cloudprnt';

    public const CONNECTION_EPSON_SDP = 'epson_sdp';

    public const CONNECTION_TYPES = [
        self::CONNECTION_NETWORK,
        self::CONNECTION_CLOUDPRNT,
        self::CONNECTION_EPSON_SDP,
    ];

    /*
     * Anschlussarten, bei denen der Drucker seine Bons selbst abholt.
     */
    public const CLOUD_CONNECTION_TYPES = [
        self::CONNECTION_CLOUDPRNT,
        self::CONNECTION_EPSON_SDP,
    ];

    /*
     * Ein Cloud-Drucker fragt standardmäßig alle paar Sekunden an.
     * Kommt länger nichts, gilt er als offline.
     */
    public const CLOUD_ONLINE_SECONDS = 60;

    public const PRINT_TRIGGER_IMMEDIATE = 'immediate';
    public const PRINT_TRIGGER_ON_ITEM_COMPLETE = 'on_item_complete';
    public const PRINT_TRIGGER_ON_JOB_COMPLETE = 'on_job_complete';

    protected $fillable = [
        'name',
        'connection_type',
        'host',
        'ip_address',
        'port',
        'characters_per_line',
        'is_active',
        'print_trigger',
        'cloud_device_id',
        'last_seen_at',
        'last_status',
    ];

    protected $hidden = [
        'cloud_token',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'characters_per_line' => 'integer',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        /*
         * Jeder Cloud-Drucker bekommt eine eigene, geheime Adresse.
         * Der Token bleibt beim Wechsel der Anschlussart erhalten.
         */
        static::saving(function (Printer $printer): void {
            if ($printer->isCloud() && ! $printer->cloud_token) {
                $printer->cloud_token = Str::random(40);
            }
        });
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(ProductCategory::class);
    }

    public function cloudDocuments(): HasMany
    {
        return $this->hasMany(CloudPrintDocument::class);
    }

    /**
     * Holt der Drucker seine Bons selbst ab (CloudPRNT oder Epson SDP)?
     */
    public function isCloud(): bool
    {
        return in_array($this->connection_type, self::CLOUD_CONNECTION_TYPES, true);
    }

    public function isCloudPrnt(): bool
    {
        return $this->connection_type === self::CONNECTION_CLOUDPRNT;
    }

    public function isEpsonSdp(): bool
    {
        return $this->connection_type === self::CONNECTION_EPSON_SDP;
    }

    public function connectionLabel(): string
    {
        return match ($this->connection_type) {
            self::CONNECTION_CLOUDPRNT => 'Star CloudPRNT',
            self::CONNECTION_EPSON_SDP => 'Epson Server Direct Print',
            default => 'Netzwerk',
        };
    }

    /**
     * Adresse, die im Webinterface des Druckers als Server-URL
     * eingetragen wird (CloudPRNT bzw. Server Direct Print).
     */
    public function cloudUrl(): ?string
    {
        if (! $this->cloud_token || ! $this->isCloud()) {
            return null;
        }

        return route(
            $this->isEpsonSdp() ? 'epson-sdp' : 'cloudprnt',
            ['token' => $this->cloud_token]
        );
    }

    public function isCloudOnline(): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subSeconds(self::CLOUD_ONLINE_SECONDS));
    }

    public function printsImmediately(): bool
    {
        return $this->print_trigger === self::PRINT_TRIGGER_IMMEDIATE;
    }

    public function printsWhenJobCompletes(): bool
    {
        return $this->print_trigger === self::PRINT_TRIGGER_ON_JOB_COMPLETE;
    }
}
