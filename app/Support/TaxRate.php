<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductCategory;

/**
 * Umsatzsteuersätze (Österreich).
 *
 * Reihenfolge und Buchstaben wie die RKSV-Beträge: Normal (A, 20 %),
 * Ermäßigt-1 (B, 10 %), Ermäßigt-2 (C, 13 %), Null (D, 0 %).
 * Ohne festgelegten Satz gilt 20 % (nie zu niedrig).
 */
class TaxRate
{
    public const DEFAULT = 20.0;

    /** Satz => Buchstabe auf dem Beleg */
    public const LETTERS = [
        '20' => 'A',
        '10' => 'B',
        '13' => 'C',
        '0' => 'D',
    ];

    /** @return array<int, float> */
    public static function all(): array
    {
        return array_map('floatval', array_keys(self::LETTERS));
    }

    /** @return array<string, string> für Auswahlfelder: Wert => Beschriftung */
    public static function options(): array
    {
        $options = [];

        foreach (self::all() as $rate) {
            $options[self::key($rate)] = self::label($rate);
        }

        return $options;
    }

    public static function key(float|int|string|null $rate): string
    {
        return (string) (0 + round((float) ($rate ?? self::DEFAULT), 2));
    }

    public static function normalize(float|int|string|null $rate): float
    {
        return $rate === null || $rate === '' ? self::DEFAULT : round((float) $rate, 2);
    }

    public static function label(float|int|string|null $rate): string
    {
        return self::key($rate).' %';
    }

    public static function letter(float|int|string|null $rate): string
    {
        return self::LETTERS[self::key($rate)] ?? '?';
    }

    /**
     * Wirksamer Satz eines Produkts: eigener Satz, sonst der Kategorie,
     * sonst 20 %.
     */
    public static function forProduct(?Product $product): float
    {
        if (! $product) {
            return self::DEFAULT;
        }

        if ($product->tax_rate !== null) {
            return self::normalize($product->tax_rate);
        }

        $categoryRate = $product->relationLoaded('category')
            ? $product->category?->tax_rate
            : ProductCategory::query()->whereKey($product->product_category_id)->value('tax_rate');

        return self::normalize($categoryRate);
    }

    public static function forProductId(?int $productId): float
    {
        return self::forProduct($productId ? Product::withTrashed()->find($productId) : null);
    }

    /** Anzahl Kategorien ohne festgelegten Satz (Hinweis im Admin). */
    public static function missingCategoryCount(?\App\Models\User $user = null): int
    {
        return ProductCategory::query()->managedBy($user)->whereNull('tax_rate')->count();
    }
}
