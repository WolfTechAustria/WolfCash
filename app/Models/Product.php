<?php

namespace App\Models;

use App\Services\ProductDeletion;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    // Alte Bestellungen zeigen weiter den Namen, siehe ProductDeletion
    use SoftDeletes;

    public const PRINT_GROUPED = 'grouped';
    public const PRINT_SPLIT = 'split';
    public const PRINT_NONE = 'no_print';

    protected $fillable = [
        'name',
        'description',
        'price',
        'available_quantity',
        'is_active',
        'product_category_id',
        'print_mode',
        'sort_order',
        'blocked_at',
        'is_deposit',
        'deposit_product_id',
        'tax_rate',
    ];

    protected function casts(): array
    {
        return [
            'blocked_at' => 'datetime',
            'is_deposit' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn (Product $product) => app(ProductDeletion::class)->detach([$product->id]));

        /*
         * Jede Bestandsänderung (Admin, Abbuchung, Storno, Sperre
         * durch die Küche) live an die Kassen melden.
         */
        static::saved(function (Product $product): void {
            if ($product->wasRecentlyCreated || $product->wasChanged(['available_quantity', 'blocked_at'])) {
                app(StockService::class)->broadcast([$product->id]);
            }
        });
    }

    /**
     * Nur Produkte aus Kategorien aktiver Vereine.
     */
    public function scopeOnSale(Builder $query): Builder
    {
        if (Club::allActive()) {
            return $query;
        }

        return $query->whereIn(
            $query->qualifyColumn('product_category_id'),
            ProductCategory::query()->onSale()->select('id')
        );
    }

    /**
     * Produkte, die dieser Benutzer bearbeiten darf.
     */
    public function scopeManagedBy(Builder $query, ?User $user): Builder
    {
        return $query->ofClub($user?->restrictedClub());
    }

    /**
     * Produkte aus Kategorien dieses Vereins (null = alle).
     */
    public function scopeOfClub(Builder $query, ?Club $club): Builder
    {
        if (! $club) {
            return $query;
        }

        return $query->whereIn(
            $query->qualifyColumn('product_category_id'),
            ProductCategory::query()->ofClub($club)->select('id')
        );
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class,'product_category_id');
    }

    /**
     * Pfandartikel, der beim Verkauf automatisch mitgebucht wird.
     */
    public function depositProduct()
    {
        return $this->belongsTo(self::class, 'deposit_product_id');
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reservations()
    {
        return $this->hasMany(ProductReservation::class);
    }

    public function isUnlimited(): bool
    {
        return $this->available_quantity === -1;
    }

    /**
     * Von der Küche vorübergehend gesperrt.
     */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * Nicht bestellbar: kein Bestand mehr oder gesperrt.
     */
    public function isSoldOut(): bool
    {
        return $this->isBlocked() || $this->available_quantity === 0;
    }

    public function selfOrderItems()
    {
        return $this->hasMany(
            SelfOrderItem::class
        );
    }
}
