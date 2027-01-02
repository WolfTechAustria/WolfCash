<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Produktgruppe. club_id = NULL heißt hier „gemeinsam“ (alle Vereine
 * dürfen sie verwenden), sonst gehört sie einem Verein (echte ID).
 */
class ProductGroup extends Model
{
    protected $fillable = [
        'name',
        'sort_order',
        'club_id',
    ];

    public function categories()
    {
        return $this->hasMany(ProductCategory::class);
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * An Kasse und Self Order: nur Gruppen mit Kategorien aktiver
     * Vereine. Sind alle Vereine aktiv, bleibt alles wie bisher.
     */
    public function scopeOnSale(Builder $query): Builder
    {
        if (Club::allActive()) {
            return $query;
        }

        return $query->whereHas('categories', fn (Builder $q) => $q->onSale());
    }

    /**
     * Sichtbar/verwendbar für diesen Benutzer: gemeinsame und eigene.
     */
    public function scopeUsableBy(Builder $query, ?User $user): Builder
    {
        return $query->usableInClub($user?->restrictedClub());
    }

    /**
     * Gemeinsame Gruppen und die dieses Vereins (null = alle).
     */
    public function scopeUsableInClub(Builder $query, ?Club $club): Builder
    {
        if (! $club) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->whereNull($q->qualifyColumn('club_id'))
            ->orWhere($q->qualifyColumn('club_id'), $club->id));
    }

    public function isEditableBy(?User $user): bool
    {
        if ($user?->isAdmin()) {
            return true;
        }

        $club = $user?->restrictedClub();

        return $user?->isClubAdmin() && $club && $this->club_id === $club->id;
    }
}