<?php

namespace App\Services;

use App\Models\PricePromotion;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Aktueller Verkaufspreis eines Produkts: Normalpreis oder der
 * günstigste Preis aller gerade laufenden Preisaktionen. Pfand hat
 * nie einen Aktionspreis.
 *
 * Die aktiven Aktionen werden je Request einmal geladen.
 */
class PriceResolver
{
    /** @var Collection<int, PricePromotion>|null */
    private ?Collection $promotions = null;

    /**
     * @return array{price: float, regular_price: ?float, price_promotion_id: ?int, promotion_name: ?string}
     */
    public function resolve(Product $product, ?Carbon $at = null): array
    {
        $regular = round((float) $product->price, 2);

        $result = [
            'price' => $regular,
            'regular_price' => null,
            'price_promotion_id' => null,
            'promotion_name' => null,
        ];

        if ($product->is_deposit) {
            return $result;
        }

        $at ??= now();

        foreach ($this->promotions() as $promotion) {
            if (! $this->appliesTo($promotion, $product) || ! $promotion->isRunningAt($at)) {
                continue;
            }

            $price = $promotion->priceFor($regular);

            if ($price < $result['price'] - 0.0001) {
                $result = [
                    'price' => $price,
                    'regular_price' => $regular,
                    'price_promotion_id' => $promotion->id,
                    'promotion_name' => $promotion->name,
                ];
            }
        }

        return $result;
    }

    public function price(Product $product, ?Carbon $at = null): float
    {
        return $this->resolve($product, $at)['price'];
    }

    /**
     * Nach dem Speichern einer Aktion neu laden.
     */
    public function flush(): void
    {
        $this->promotions = null;
    }

    private function appliesTo(PricePromotion $promotion, Product $product): bool
    {
        return $promotion->products->contains('id', $product->id)
            || ($product->product_category_id && $promotion->categories->contains('id', $product->product_category_id));
    }

    /**
     * @return Collection<int, PricePromotion>
     */
    private function promotions(): Collection
    {
        // Preisaktionen ausgeschaltet (Einstellungen → Funktionen): immer Normalpreis
        if (! \App\Support\Features::enabled(\App\Support\Features::PRICE_PROMOTIONS)) {
            return $this->promotions ??= new Collection;
        }

        return $this->promotions ??= PricePromotion::query()
            ->where('is_active', true)
            ->with(['products:id', 'categories:id'])
            ->get();
    }
}
