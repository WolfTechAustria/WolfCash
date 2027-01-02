<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Models\ProductionStation;

class ProductCategory extends Model
{
    protected $fillable = [
        'product_group_id',
        'printer_id',
        'production_station_id',
        'name',
        'sort_order',
        'club_id',
        'tax_rate',
    ];

    public function group()
    {
        return $this->belongsTo(ProductGroup::class, 'product_group_id');
    }

    public function printer()
    {
        return $this->belongsTo(Printer::class);
    }

    public function productionStation()
    {
        return $this->belongsTo(ProductionStation::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function club(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * Nur Kategorien aktiver Vereine (Kasse, Self Order, Küche).
     */
    public function scopeOnSale(Builder $query): Builder
    {
        return Club::constrainActive($query, $query->qualifyColumn('club_id'));
    }

    /**
     * Kategorien, die dieser Benutzer bearbeiten darf (Vereins-Admins:
     * nur die des eigenen Vereins).
     */
    public function scopeManagedBy(Builder $query, ?User $user): Builder
    {
        return $query->ofClub($user?->restrictedClub());
    }

    /**
     * Kategorien dieses Vereins (null = alle).
     */
    public function scopeOfClub(Builder $query, ?Club $club): Builder
    {
        return $club ? $club->constrain($query, $query->qualifyColumn('club_id')) : $query;
    }
}
