<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;

/**
 * Legt Gruppen, Kategorien und Produkte an (Admin-Seiten und
 * Einrichtungs-Assistent). Eingaben und Rechte prüft der Aufrufer.
 */
class MenuEntries
{
    public function __construct(
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  int|null  $clubId  null = gemeinsame Gruppe
     */
    public function createGroup(string $name, ?int $clubId): ProductGroup
    {
        return ProductGroup::create([
            'name' => $name,
            'club_id' => $clubId,
            'sort_order' => (int) ProductGroup::max('sort_order') + 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCategory(array $data): ProductCategory
    {
        return ProductCategory::create([
            ...$data,
            'club_id' => Club::normalizeId($data['club_id'] ?? null),
            'sort_order' => (int) ProductCategory::where('product_group_id', $data['product_group_id'])
                ->max('sort_order') + 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createProduct(array $data): Product
    {
        $data['sort_order'] = (int) Product::where('product_category_id', $data['product_category_id'])
            ->max('sort_order') + 1;

        $product = Product::create($data);

        $this->logger->log(
            ActivityLog::PRODUCT_CREATED,
            sprintf(
                'Produkt „%s“ angelegt (%s €)',
                $product->name,
                number_format((float) $product->price, 2, ',', '.')
            ),
            $product,
            ['attributes' => $data],
        );

        return $product;
    }
}
