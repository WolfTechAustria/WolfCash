<?php

namespace App\Livewire\Pos\Concerns;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Services\StockService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * Gemeinsame Produktraster- und Warenkorb-Logik für die
 * Kellner-Kasse (Tischauswahl) und die stationäre
 * Selbstbedienungskasse (kein Tisch).
 *
 * Warenkorbmengen werden über den StockService serverseitig
 * reserviert und sind damit für alle Kassen live vom Bestand
 * abgezogen.
 */
trait ManagesProductCart
{
    public array $cart = [];

    public array $orderItems = [];

    public ?int $activeGroup = null;

    public ?int $activeCategory = null;

    /*
     * Eindeutiger Besitzer der Reservierungen dieses Warenkorbs.
     */
    #[Locked]
    public string $cartHolder = '';

    public function setGroup(int $groupId): void
    {
        $this->activeGroup = $groupId;

        /*
         * "Alle" ist der Default beim Gruppenwechsel: alle Produkte
         * der Gruppe über alle Kategorien hinweg, keine Zwangsauswahl
         * einer Unterkategorie mehr.
         */
        $this->activeCategory = null;
    }

    public function setCategory(?int $categoryId): void
    {
        $this->activeCategory = $categoryId;
    }

    public function addProduct(int $productId): void
    {
        // Nur Artikel aktiver Vereine (Speisekarte kann umgestellt worden sein)
        $product = Product::query()
            ->onSale()
            ->find($productId);

        if (! $product || $product->isSoldOut()) {
            return;
        }

        /*
         * Weitere Stück landen in der Zeile ohne Notiz; aufgeteilte
         * Zeilen mit eigener Notiz bleiben unverändert.
         */
        $lineKey = null;

        foreach ($this->cart as $key => $line) {
            if ((int) $line['id'] === $productId && trim((string) ($line['note'] ?? '')) === '') {
                $lineKey = (string) $key;

                break;
            }
        }

        if ($lineKey === null) {
            $lineKey = $this->newLineKey();

            $this->cart[$lineKey] = [
                'id' => $product->id,
                'name' => $product->name,
                'price' => $product->price,
                'quantity' => 0,
                'note' => '',
            ];
        }

        $this->setLineQuantity(
            $lineKey,
            (int) $this->cart[$lineKey]['quantity'] + 1
        );

        // Nur bei tatsächlich reservierter Menge; die Kellner-Kasse ignoriert das Event bewusst.
        if (isset($this->cart[$lineKey])) {
            $this->dispatch('cart-item-added');
        }
    }

    public function removeProduct(string $lineKey): void
    {
        if (! isset($this->cart[$lineKey])) {
            return;
        }

        $this->setLineQuantity(
            $lineKey,
            (int) $this->cart[$lineKey]['quantity'] - 1
        );
    }

    public function increaseProduct(string $lineKey): void
    {
        if (! isset($this->cart[$lineKey])) {
            return;
        }

        $this->setLineQuantity(
            $lineKey,
            (int) $this->cart[$lineKey]['quantity'] + 1
        );
    }

    /**
     * Direkt eingegebene Menge; 0 bzw. leer entfernt die Position.
     */
    public function setProductQuantity(string $lineKey, mixed $quantity): void
    {
        if (! isset($this->cart[$lineKey])) {
            return;
        }

        $requested = is_numeric($quantity)
            ? min(999, max(0, (int) $quantity))
            : 0;

        $name = $this->cart[$lineKey]['name'];

        $this->setLineQuantity($lineKey, $requested);

        $granted = (int) ($this->cart[$lineKey]['quantity'] ?? 0);

        if ($granted < $requested) {
            $this->addError(
                'cart',
                $granted > 0
                    ? "Nur noch {$granted} × {$name} verfügbar."
                    : "{$name} ist nicht mehr verfügbar."
            );
        }
    }

    /**
     * Trennt 1 Stück als eigene Zeile mit eigener Notiz ab
     * (z. B. 1 von 12 Schnitzel „ohne Ketchup“). Die Gesamtmenge
     * und damit die Reservierung bleiben gleich.
     */
    public function splitLine(string $lineKey): void
    {
        $line = $this->cart[$lineKey] ?? null;

        if (! $line || (int) $line['quantity'] < 2) {
            return;
        }

        $cart = [];

        foreach ($this->cart as $key => $item) {
            if ((string) $key !== $lineKey) {
                $cart[$key] = $item;

                continue;
            }

            $cart[$key] = [...$item, 'quantity' => (int) $item['quantity'] - 1];
            $cart[$this->newLineKey()] = [...$item, 'quantity' => 1, 'note' => ''];
        }

        $this->cart = $cart;
    }

    /**
     * Reserviert die Gesamtmenge des Produkts über alle Zeilen und
     * übernimmt die tatsächlich verfügbare Menge in diese Zeile.
     */
    protected function setLineQuantity(string $lineKey, int $quantity): void
    {
        $stock = app(StockService::class);
        $productId = (int) $this->cart[$lineKey]['id'];

        $others = 0;

        foreach ($this->cart as $key => $line) {
            if ((string) $key !== $lineKey && (int) $line['id'] === $productId) {
                $others += (int) $line['quantity'];
            }
        }

        $granted = $stock->reserve(
            $this->cartHolder(),
            $productId,
            $others + max(0, $quantity)
        ) - $others;

        if ($granted <= 0) {
            unset($this->cart[$lineKey]);
        } else {
            $this->cart[$lineKey]['quantity'] = $granted;
        }

        $stock->touch($this->cartHolder());
    }

    protected function newLineKey(): string
    {
        do {
            $key = 'l'.Str::lower(Str::random(8));
        } while (isset($this->cart[$key]));

        return $key;
    }

    /**
     * Leert den Warenkorb und gibt alle Reservierungen frei.
     */
    protected function releaseCart(): void
    {
        if ($this->cartHolder !== '') {
            app(StockService::class)->release($this->cartHolder);
        }

        $this->cart = [];
    }

    protected function cartHolder(): string
    {
        if ($this->cartHolder === '') {
            $this->cartHolder = 'pos:'.Str::uuid();
        }

        return $this->cartHolder;
    }

    /**
     * Live-Signal einer anderen Kasse: nur neu rendern.
     */
    #[On('echo:stock,.stock.changed')]
    public function refreshStock(): void
    {
    }

    public function getTotalProperty(): float
    {
        $total = 0.0;

        /*
         * Bereits bonierte, nicht stornierte Positionen.
         */
        foreach ($this->orderItems as $item) {
            $total +=
                (float) $item['price']
                * (int) $item['open_quantity'];
        }

        /*
         * Noch nicht bonierte Warenkorbpositionen.
         */
        foreach ($this->cart as $item) {
            $total +=
                (float) $item['price']
                * (int) $item['quantity'];
        }

        return round($total, 2);
    }

    /**
     * @return array{
     *     groups: Collection<int, ProductGroup>,
     *     categories: Collection<int, ProductCategory>,
     *     products: Collection<int, Product>,
     *     stock: array<int, int|null>,
     * }
     */
    protected function loadProductCatalog(): array
    {
        if (! $this->activeGroup) {
            $firstGroup = ProductGroup::query()
                ->onSale()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->first();

            if ($firstGroup) {
                $this->activeGroup = $firstGroup->id;
            }

            /*
             * Auch beim initialen Laden ist "Alle" der Default —
             * keine Kategorie wird mehr automatisch vorausgewählt.
             */
        }

        $categoryIdsInGroup = $this->activeGroup
            ? ProductCategory::query()
                ->onSale()
                ->where('product_group_id', $this->activeGroup)
                ->pluck('id')
            : collect();

        $products = match (true) {
            $this->activeCategory !== null => Product::query()
                ->onSale()
                ->where('product_category_id', $this->activeCategory)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),

            $this->activeGroup !== null => Product::query()
                ->whereIn('product_category_id', $categoryIdsInGroup)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),

            default => collect(),
        };

        return [
            'groups' => ProductGroup::query()
                ->onSale()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),

            'categories' => $this->activeGroup
                ? ProductCategory::query()
                    ->onSale()
                    ->where(
                        'product_group_id',
                        $this->activeGroup
                    )
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get()
                : collect(),

            'products' => $products,

            /*
             * Verbleibender Bestand je Produkt (null = unbegrenzt),
             * bereits abzüglich aller Warenkorb-Reservierungen.
             */
            'stock' => app(StockService::class)->remainingMap($products),
        ];
    }
}
