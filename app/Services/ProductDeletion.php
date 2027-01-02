<?php

namespace App\Services;

use App\Models\PricePromotion;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Produkte löschen, ohne alte Verkäufe zu verlieren: verkaufte Produkte
 * bleiben als gelöscht gespeichert (Name in Bestellungen und Berichten),
 * nie verkaufte verschwinden ganz.
 */
class ProductDeletion
{
    private const CHUNK = 500;

    /**
     * Verweise lösen, die das endgültige Löschen per Fremdschlüssel
     * mitnähme: Warenkorb-Reservierungen, Pfand, Preisaktionen.
     *
     * @param  array<int, int>  $ids
     */
    public function detach(array $ids): void
    {
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            DB::table('product_reservations')->whereIn('product_id', $chunk)->delete();
            DB::table('products')->whereIn('deposit_product_id', $chunk)->update(['deposit_product_id' => null]);
            DB::table('price_promotion_product')->whereIn('product_id', $chunk)->delete();
        }
    }

    /**
     * Viele Produkte auf einmal löschen (Zurücksetzen der Speisekarte).
     * Preisaktionen, die danach für nichts mehr gelten, fallen weg.
     *
     * @param  Collection<int, int>  $ids
     */
    public function deleteMany(Collection $ids): void
    {
        $promotions = collect();

        foreach ($ids->chunk(self::CHUNK) as $chunk) {
            $promotions = $promotions->merge(
                DB::table('price_promotion_product')->whereIn('product_id', $chunk->all())->pluck('price_promotion_id')
            );

            $this->detach($chunk->values()->all());

            DB::table('products')->whereIn('id', $chunk->all())->update(['deleted_at' => now()]);
        }

        $this->deleteEmptyPromotions($promotions);
        $this->prune();
    }

    /**
     * @param  Collection<int, int>  $ids
     */
    public function deleteEmptyPromotions(Collection $ids): void
    {
        foreach ($ids->unique()->chunk(self::CHUNK) as $chunk) {
            PricePromotion::query()
                ->whereKey($chunk->all())
                ->whereDoesntHave('products')
                ->whereDoesntHave('categories')
                ->delete();
        }
    }

    /**
     * Gelöschte Produkte ohne Verkäufe endgültig entfernen. Offene
     * Self-Orders brauchen ihr Produkt noch.
     */
    public function prune(): void
    {
        Product::onlyTrashed()
            ->whereNotExists(fn ($query) => $query->from('order_items')->whereColumn('order_items.product_id', 'products.id'))
            ->whereNotExists(fn ($query) => $query->from('self_order_items')->whereColumn('self_order_items.product_id', 'products.id'))
            ->toBase()
            ->delete();
    }
}
