<?php

namespace App\Livewire\Pos\Concerns;

use App\Models\Product;
use App\Services\PriceResolver;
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

        if (! $product || $product->isSoldOut() || $product->is_deposit) {
            return;
        }

        /*
         * Weitere Stück landen in der Zeile ohne Notiz; aufgeteilte
         * Zeilen mit eigener Notiz bleiben unverändert.
         */
        $lineKey = null;

        foreach ($this->cart as $key => $line) {
            if (empty($line['is_deposit']) && (int) $line['id'] === $productId && trim((string) ($line['note'] ?? '')) === '') {
                $lineKey = (string) $key;

                break;
            }
        }

        if ($lineKey === null) {
            $lineKey = $this->newLineKey();

            $this->cart[$lineKey] = [
                'id' => $product->id,
                'name' => $product->name,
                // Normal- oder Aktionspreis (Preisaktionen)
                ...app(PriceResolver::class)->resolve($product),
                'quantity' => 0,
                'note' => '',
                'deposit_product_id' => $product->deposit_product_id,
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

        if ($this->isDepositLine($lineKey)) {
            $this->changeDepositLine($lineKey, 'removeProduct' === 'increaseProduct' ? 1 : -1);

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

        if ($this->isDepositLine($lineKey)) {
            $this->changeDepositLine($lineKey, 'increaseProduct' === 'increaseProduct' ? 1 : -1);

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

        if ($this->isDepositLine($lineKey)) {
            $this->changeDepositLine($lineKey, (is_numeric($quantity) ? (int) $quantity : 0) - (int) $this->cart[$lineKey]['quantity']);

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

        if (! $line || (int) $line['quantity'] < 2 || ! empty($line['is_deposit'])) {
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

        $this->syncDeposits();
    }

    /* ---------------- Pfand ---------------- */

    /*
     * Pfandrückgabe-Popup
     */
    public bool $showDepositReturn = false;

    public ?int $depositReturnProductId = null;

    public string $depositReturnQuantity = '1';

    protected function isDepositLine(string $lineKey): bool
    {
        return ! empty($this->cart[$lineKey]['is_deposit']);
    }

    /**
     * Pfandzeilen (dep*) haben immer die Menge der zugehörigen Artikel
     * im Warenkorb; Rückgaben (ret*) bleiben unverändert.
     */
    protected function syncDeposits(): void
    {
        $required = [];

        foreach ($this->cart as $line) {
            if (! empty($line['is_deposit']) || empty($line['deposit_product_id'])) {
                continue;
            }

            $depositId = (int) $line['deposit_product_id'];
            $required[$depositId] = ($required[$depositId] ?? 0) + (int) $line['quantity'];
        }

        foreach ($this->cart as $key => $line) {
            if (str_starts_with((string) $key, 'dep') && ! isset($required[(int) $line['id']])) {
                unset($this->cart[$key]);
            }
        }

        if ($required === []) {
            return;
        }

        $deposits = Product::query()
            ->whereKey(array_keys($required))
            ->where('is_deposit', true)
            ->get()
            ->keyBy('id');

        foreach ($required as $depositId => $quantity) {
            $deposit = $deposits->get($depositId);
            $key = 'dep'.$depositId;

            if (! $deposit || $quantity <= 0) {
                unset($this->cart[$key]);

                continue;
            }

            $this->cart[$key] = [
                'id' => $deposit->id,
                'name' => $deposit->name,
                'price' => $deposit->price,
                'quantity' => $quantity,
                'note' => '',
                'is_deposit' => true,
            ];
        }
    }

    /**
     * Rückgabezeilen lassen sich per +/− ändern; Pfandzeilen folgen
     * nur den Artikeln.
     */
    protected function changeDepositLine(string $lineKey, int $delta): void
    {
        if (! str_starts_with($lineKey, 'ret')) {
            return;
        }

        $quantity = min(999, (int) $this->cart[$lineKey]['quantity'] + $delta);

        if ($quantity <= 0) {
            unset($this->cart[$lineKey]);

            return;
        }

        $this->cart[$lineKey]['quantity'] = $quantity;
    }

    public function getDepositProductsProperty(): Collection
    {
        return Product::query()
            ->where('is_deposit', true)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function openDepositReturn(): void
    {
        $this->depositReturnProductId = $this->depositProducts->first()?->id;
        $this->depositReturnQuantity = '1';
        $this->resetErrorBag('depositReturn');
        $this->showDepositReturn = true;
    }

    public function closeDepositReturn(): void
    {
        $this->showDepositReturn = false;
    }

    /**
     * Zurückgegebene Becher als Minuszeile in den Warenkorb: wird mit
     * der Bestellung verrechnet oder (allein) bar ausbezahlt.
     */
    public function addDepositReturn(): void
    {
        $deposit = $this->depositProducts->firstWhere('id', (int) $this->depositReturnProductId);
        $quantity = (int) $this->depositReturnQuantity;

        if (! $deposit) {
            $this->addError('depositReturn', 'Bitte einen Pfandartikel wählen.');

            return;
        }

        if ($quantity < 1 || $quantity > 999) {
            $this->addError('depositReturn', 'Bitte eine Anzahl von 1 bis 999 angeben.');

            return;
        }

        $key = 'ret'.$deposit->id;

        $this->cart[$key] = [
            'id' => $deposit->id,
            'name' => $deposit->name.' Rückgabe',
            'price' => -1 * (float) $deposit->price,
            'quantity' => (int) ($this->cart[$key]['quantity'] ?? 0) + $quantity,
            'note' => '',
            'is_deposit' => true,
            'deposit_return' => true,
        ];

        $this->showDepositReturn = false;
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
    /**
     * Warenkorb mit den Preisen zum Zeitpunkt des Bonierens: eine
     * Preisaktion kann beginnen oder enden, während etwas im
     * Warenkorb liegt. Pfand und Rückgaben behalten ihren Preis.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function pricedCart(): array
    {
        $resolver = app(PriceResolver::class);
        $products = Product::query()
            ->whereIn('id', collect($this->cart)->reject(fn (array $line) => ! empty($line['is_deposit']))->pluck('id'))
            ->get()
            ->keyBy('id');

        $cart = $this->cart;

        foreach ($cart as $key => $line) {
            if (! empty($line['is_deposit']) || ! ($product = $products->get((int) $line['id']))) {
                continue;
            }

            $cart[$key] = [...$line, ...$resolver->resolve($product)];
        }

        return $cart;
    }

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
                ->where('is_deposit', false)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),

            $this->activeGroup !== null => Product::query()
                ->whereIn('product_category_id', $categoryIdsInGroup)
                ->where('is_active', true)
                ->where('is_deposit', false)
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

            // Normal- bzw. Aktionspreis je Produkt
            'prices' => $products->mapWithKeys(fn (Product $product) => [$product->id => app(PriceResolver::class)->resolve($product)])->all(),

            /*
             * Verbleibender Bestand je Produkt (null = unbegrenzt),
             * bereits abzüglich aller Warenkorb-Reservierungen.
             */
            'stock' => app(StockService::class)->remainingMap($products),
        ];
    }
}
