<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Veranstaltung über einen oder mehrere Geschäftstage (z. B. Zeltfest
 * Fr–So). Ausgewertet werden die Tagesabschlüsse im Zeitraum.
 */
class Event extends Model
{
    protected $fillable = [
        'name',
        'starts_on',
        'ends_on',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return Collection<int, Carbon>
     */
    public function days(): Collection
    {
        $days = collect();

        for ($day = $this->starts_on->copy(); $day->lte($this->ends_on); $day->addDay()) {
            $days->push($day->copy());
        }

        return $days;
    }

    public function periodLabel(): string
    {
        return $this->starts_on->isSameDay($this->ends_on)
            ? $this->starts_on->format('d.m.Y')
            : $this->starts_on->format('d.m.').'–'.$this->ends_on->format('d.m.Y');
    }
}
