<?php

namespace App\Livewire\SelfOrder;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Table;
use App\Models\TableOrderSession;
use App\Models\Setting;
use Livewire\Component;
use App\Models\SelfOrder;
use App\Models\SelfOrderItem;
use Illuminate\Support\Facades\DB;
use App\Services\SelfOrderPaymentService;
use App\Services\PriceResolver;
use App\Services\StockService;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;



class Index extends Component
{
    public TableOrderSession $tableSession;

    public Table $table;

    public ?int $activeGroup = null;

    public ?int $activeCategory = null;

    public bool $creatingSelfOrder = false;

    public ?int $selfOrderId = null;

    /**
     * Produkt-ID => Warenkorbposition
     */
    public array $cart = [];

    public bool $cartOpen = false;

    /*
     * Eindeutiger Besitzer der Bestandsreservierungen
     * dieses Gast-Warenkorbs.
     */
    #[Locked]
    public string $cartHolder = '';

    public function mount(?string $token = null,?TableOrderSession $tableSession = null): void
    {
        if ($tableSession) {

            /*
             * Diese Variante darf nur über unsere
             * signed Route aufgerufen werden.
             */
            $session = $tableSession;

        } else {

            if (! $token) {
                abort(404);
            }

            $tokenHash = hash(
                'sha256',
                $token
            );

            $session = TableOrderSession::query()
                ->with('table')
                ->where(
                    'token_hash',
                    $tokenHash
                )
                ->first();

            abort_unless(
                $session !== null,
                404,
                'Self-Order-Token wurde nicht gefunden.'
            );
        }

        $session->loadMissing('table');

        abort_unless(
            $session->isUsable(),
            403,
            'Diese Tischbestellung ist nicht mehr verfügbar.'
        );

        abort_unless(
            Setting::selfOrderingEnabled(),
            403,
            'Self Ordering ist momentan nicht verfügbar.'
        );

        abort_unless(
            $session->table->self_order_enabled,
            403,
            'Self Ordering ist für diesen Tisch momentan nicht verfügbar.'
        );

        $this->tableSession = $session;

        $this->table = $session->table;

        session()->put(
            'self_order_table_session_id',
            $session->id
        );

        /*
         * Ab hier deine bereits vorhandene
         * Produktgruppen-/Kategorie-Initialisierung.
         */
        $firstGroup = ProductGroup::query()
            ->onSale()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->first();

        if (! $firstGroup) {
            return;
        }

        $this->activeGroup =
            $firstGroup->id;

        /*
         * Wie in der Kellner-Kasse: "Alle" Kategorien der Gruppe
         * sind der Default.
         */
        $this->activeCategory = null;
    }

    public function setGroup(
        int $groupId
    ): void {
        $groupExists =
            ProductGroup::query()
                ->onSale()
                ->whereKey($groupId)
                ->exists();

        if (! $groupExists) {
            return;
        }

        $this->activeGroup =
            $groupId;

        $this->activeCategory = null;
    }

    public function setCategory(
        ?int $categoryId
    ): void {
        if ($categoryId === null) {
            $this->activeCategory = null;

            return;
        }

        $category = ProductCategory::query()
            ->onSale()
            ->whereKey($categoryId)
            ->where(
                'product_group_id',
                $this->activeGroup
            )
            ->first();

        if (! $category) {
            return;
        }

        $this->activeCategory =
            $category->id;
    }

    public function addProduct(
        int $productId
    ): void {
        $product = Product::query()
            ->onSale()
            ->whereKey($productId)
            ->where('is_active', true)
            ->first();

        if (! $product || $product->is_deposit) {
            return;
        }

        if ($product->isSoldOut()) {
            return;
        }

        /*
         * Produkt muss zu den aktuell dargestellten Produkten
         * gehören (gewählte Kategorie bzw. bei "Alle" die Gruppe).
         */
        if (! in_array(
            (int) $product->product_category_id,
            $this->visibleCategoryIds(),
            true
        )) {
            return;
        }

        $currentQuantity = (int) (
            $this->cart[$productId]['quantity']
            ?? 0
        );

        if (! isset(
            $this->cart[$productId]
        )) {
            /*
             * Preis stammt ausschließlich vom Server.
             */
            $this->cart[$productId] = [
                'id' =>
                    $product->id,

                'name' =>
                    $product->name,

                // Normal- oder Aktionspreis (Preisaktionen)
                ...app(PriceResolver::class)->resolve($product),

                'quantity' =>
                    0,

                'note' =>
                    '',
            ];
        }

        /*
         * Begrenzten Bestand über die Reservierung berücksichtigen.
         */
        $this->setCartQuantity(
            $productId,
            $currentQuantity + 1
        );
    }

    public function increaseProduct(
        int $productId
    ): void {
        if (! isset(
            $this->cart[$productId]
        )) {
            return;
        }

        /*
         * Immer erneut DB prüfen.
         */
        $product = Product::query()
            ->onSale()
            ->whereKey($productId)
            ->where('is_active', true)
            ->first();

        if (
            ! $product
            || $product->isSoldOut()
        ) {
            return;
        }

        $this->setCartQuantity(
            $productId,
            (int) $this->cart[$productId]['quantity'] + 1
        );
    }

    public function removeProduct(
        int $productId
    ): void {
        if (! isset(
            $this->cart[$productId]
        )) {
            return;
        }

        $this->setCartQuantity(
            $productId,
            (int) $this->cart[$productId]['quantity'] - 1
        );
    }

    /**
     * Reserviert die gewünschte Menge und übernimmt die tatsächlich
     * verfügbare Menge in den Warenkorb.
     */
    private function setCartQuantity(
        int $productId,
        int $quantity
    ): void {
        $stock = app(StockService::class);

        $granted = $stock->reserve(
            $this->cartHolder(),
            $productId,
            $quantity
        );

        if ($granted <= 0) {
            unset(
                $this->cart[$productId]
            );
        } else {
            $this->cart[$productId]['quantity'] =
                $granted;
        }

        $stock->touch(
            $this->cartHolder()
        );
    }

    private function cartHolder(): string
    {
        if ($this->cartHolder === '') {
            $this->cartHolder =
                'self:'.Str::uuid();
        }

        return $this->cartHolder;
    }

    /**
     * Live-Signal: Bestand hat sich geändert, neu rendern.
     */
    #[On('echo:stock,.stock.changed')]
    public function refreshStock(): void
    {
    }

    public function updateNote(
        int $productId,
        string $note
    ): void {
        if (! isset(
            $this->cart[$productId]
        )) {
            return;
        }

        $this->cart[$productId]['note'] =
            trim(
                mb_substr(
                    $note,
                    0,
                    500
                )
            );
    }

    public function openCart(): void
    {
        $this->cartOpen = true;
    }

    public function closeCart(): void
    {
        $this->cartOpen = false;
    }

    public function getCartQuantityProperty(): int
    {
        return (int) collect(
            $this->cart
        )->sum('quantity');
    }

    public function getCartTotalProperty(): float
    {
        return round(
            collect(
                $this->cart
            )->sum(
                fn (array $item): float =>
                    (float) $item['price']
                    * (int) $item['quantity']
            ) + collect($this->depositLines)->sum('total'),
            2
        );
    }

    /**
     * Pfand zu den Artikeln im Warenkorb (wird automatisch mitbezahlt).
     *
     * @return list<array{product: Product, quantity: int, total: float}>
     */
    public function getDepositLinesProperty(): array
    {
        if ($this->cart === []) {
            return [];
        }

        $quantities = [];

        $products = Product::query()
            ->whereKey(array_keys($this->cart))
            ->whereNotNull('deposit_product_id')
            ->get(['id', 'deposit_product_id']);

        foreach ($products as $product) {
            $quantities[$product->deposit_product_id] = ($quantities[$product->deposit_product_id] ?? 0)
                + (int) ($this->cart[$product->id]['quantity'] ?? 0);
        }

        if ($quantities === []) {
            return [];
        }

        return Product::query()
            ->whereKey(array_keys($quantities))
            ->where('is_deposit', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (Product $deposit) => $quantities[$deposit->id] > 0)
            ->map(fn (Product $deposit) => [
                'product' => $deposit,
                'quantity' => $quantities[$deposit->id],
                'total' => round((float) $deposit->price * $quantities[$deposit->id], 2),
            ])
            ->values()
            ->all();
    }
    public function proceedToPayment(SelfOrderPaymentService $paymentService): void
    {
        if (! Setting::selfOrderingEnabled()) {
            $this->addError(
                'cart',
                'Self Ordering wurde inzwischen deaktiviert.'
            );

            return;
        }

        $this->table->refresh();

        if (! $this->table->self_order_enabled) {
            $this->addError(
                'cart',
                'Self Ordering wurde für diesen Tisch deaktiviert.'
            );

            return;
        }

        if ($this->creatingSelfOrder) {
            return;
        }

        if ($this->cart === []) {
            $this->addError(
                'cart',
                'Der Warenkorb ist leer.'
            );

            return;
        }

        if (! $this->tableSession->isUsable()) {
            $this->addError(
                'cart',
                'Diese Tischbestellung ist nicht mehr verfügbar.'
            );

            return;
        }

        $this->creatingSelfOrder = true;

        try {
            $selfOrder = DB::transaction(function (): SelfOrder {
                /*
                 * Tischsession innerhalb der Transaktion nochmals prüfen.
                 */
                $tableSession = \App\Models\TableOrderSession::query()
                    ->whereKey($this->tableSession->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $tableSession->isUsable()) {
                    throw new \RuntimeException(
                        'Diese Tischbestellung ist nicht mehr verfügbar.'
                    );
                }

                $validatedItems = [];

                $total = 0.0;

                foreach ($this->cart as $productId => $cartItem) {
                    $quantity = max(
                        0,
                        (int) ($cartItem['quantity'] ?? 0)
                    );

                    if ($quantity <= 0) {
                        continue;
                    }

                    /*
                     * Produkt IMMER erneut aus der Datenbank laden.
                     *
                     * name/price aus dem Browser-/Livewire-State
                     * werden nicht vertraut.
                     */
                    $product = Product::query()
                        ->onSale()
                        ->whereKey((int) $productId)
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->first();

                    if (! $product) {
                        throw new \RuntimeException(
                            'Ein Produkt im Warenkorb ist nicht mehr verfügbar.'
                        );
                    }

                    if ($product->isSoldOut()) {
                        throw new \RuntimeException(
                            $product->name
                            .' ist inzwischen ausverkauft.'
                        );
                    }

                    /*
                     * Begrenzten Bestand erneut kontrollieren,
                     * abzüglich der Reservierungen anderer Warenkörbe.
                     */
                    $available = app(StockService::class)
                        ->availableFor(
                            $product,
                            $this->cartHolder()
                        );

                    if (
                        $available !== null
                        && $quantity > $available
                    ) {
                        throw new \RuntimeException(
                            'Von '.$product->name
                            .' sind nur noch '
                            .$available
                            .' Stück verfügbar.'
                        );
                    }

                    // Preis zum Zeitpunkt der Bestellung (ggf. Preisaktion)
                    $resolved = app(PriceResolver::class)->resolve($product);

                    $unitPrice = round(
                        $resolved['price'],
                        2
                    );

                    $lineTotal = round(
                        $unitPrice * $quantity,
                        2
                    );

                    $note = trim(
                        mb_substr(
                            (string) ($cartItem['note'] ?? ''),
                            0,
                            500
                        )
                    );

                    $validatedItems[] = [
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'regular_price' => $resolved['regular_price'],
                        'price_promotion_id' => $resolved['price_promotion_id'],
                        'promotion_name' => $resolved['promotion_name'],
                        'tax_rate' => \App\Support\TaxRate::forProduct($product),
                        'note' => $note !== ''
                            ? $note
                            : null,
                    ];

                    $total += $lineTotal;
                }

                /*
                 * Pfand zu den Artikeln automatisch mitberechnen
                 * (Preis wie immer vom Server).
                 */
                foreach ($this->depositLines as $deposit) {
                    $validatedItems[] = [
                        'product_id' => $deposit['product']->id,
                        'name' => $deposit['product']->name,
                        'quantity' => $deposit['quantity'],
                        'unit_price' => round((float) $deposit['product']->price, 2),
                        'note' => null,
                    ];

                    $total += $deposit['total'];
                }

                $total = round(
                    $total,
                    2
                );

                if (
                    $validatedItems === []
                    || $total <= 0
                ) {
                    throw new \RuntimeException(
                        'Der Warenkorb enthält keine verrechenbaren Positionen.'
                    );
                }

                /*
                 * Ab jetzt ist dies der serverseitige Snapshot,
                 * der später bezahlt wird.
                 */
                $selfOrder = SelfOrder::create([
                    'table_order_session_id' =>
                        $tableSession->id,

                    'table_id' =>
                        $tableSession->table_id,

                    'status' =>
                        SelfOrder::STATUS_AWAITING_PAYMENT,

                    'amount' =>
                        $total,

                    'currency' =>
                        'EUR',

                    /*
                     * Zahlungsprovider setzen wir
                     * erst beim Erzeugen des Checkouts.
                     */
                    'payment_provider' =>
                        null,

                    'provider_payment_id' =>
                        null,

                    /*
                     * Falls der Zahlungsvorgang nie abgeschlossen
                     * wird, kann dieser Datensatz später verfallen.
                     */
                    'expires_at' =>
                        now()->addMinutes(15),
                ]);

                foreach ($validatedItems as $item) {
                    SelfOrderItem::create([
                        'self_order_id' =>
                            $selfOrder->id,

                        'product_id' =>
                            $item['product_id'],

                        'name' =>
                            $item['name'],

                        'quantity' =>
                            $item['quantity'],

                        'unit_price' =>
                            $item['unit_price'],

                        'regular_price' => $item['regular_price'] ?? null,
                        'price_promotion_id' => $item['price_promotion_id'] ?? null,
                        'promotion_name' => $item['promotion_name'] ?? null,
                        'tax_rate' => $item['tax_rate'] ?? null,

                        'note' =>
                            $item['note'],
                    ]);
                }

                /*
                 * Warenkorb-Reservierungen an die eingefrorene
                 * SelfOrder übergeben, damit sie während der
                 * Zahlung weiter halten.
                 */
                app(StockService::class)
                    ->transferToSelfOrder(
                        $this->cartHolder(),
                        $selfOrder
                    );

                return $selfOrder;
            });

            $this->selfOrderId =
                $selfOrder->id;

            $checkoutUrl =
                $paymentService
                    ->createCheckout(
                        $selfOrder
                    );

            $this->cart = [];
            $this->cartOpen = false;

            $this->redirect(
                $checkoutUrl
            );


            /*
             * Der Warenkorb wurde jetzt vollständig und
             * serverseitig als SelfOrder eingefroren.
             *
             * Der lokale Warenkorb darf daher geleert werden.
             */
            $this->cart = [];

            $this->cartOpen = false;

            $this->resetErrorBag('cart');

        } catch (\Throwable $exception) {
            report($exception);

            /*
             * Checkout fehlgeschlagen, der Warenkorb bleibt beim Gast:
             * Reservierungen wieder dem Warenkorb zuordnen.
             */
            if (isset($selfOrder)) {
                app(StockService::class)->release(
                    StockService::selfOrderHolder($selfOrder)
                );

                foreach (array_keys($this->cart) as $productId) {
                    $this->setCartQuantity(
                        (int) $productId,
                        (int) $this->cart[$productId]['quantity']
                    );
                }
            }

            $this->addError(
                'cart',
                $exception->getMessage()
            );
        } finally {
            $this->creatingSelfOrder = false;
        }
    }


    /**
     * Kategorien der aktuell angezeigten Produkte: die gewählte
     * Kategorie oder bei "Alle" sämtliche der aktiven Gruppe.
     *
     * @return array<int, int>
     */
    private function visibleCategoryIds(): array
    {
        if ($this->activeCategory !== null) {
            return [(int) $this->activeCategory];
        }

        if ($this->activeGroup === null) {
            return [];
        }

        return ProductCategory::query()
            ->onSale()
            ->where('product_group_id', $this->activeGroup)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function render()
    {
        $categoryIds = $this->visibleCategoryIds();

        $products = $categoryIds !== []
            ? Product::query()
                ->onSale()
                ->whereIn(
                    'product_category_id',
                    $categoryIds
                )
                ->where(
                    'is_active',
                    true
                )
                ->where('is_deposit', false)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
            : collect();

        return view(
            'livewire.self-order.index',
            [
                'groups' =>
                    ProductGroup::query()
                        ->onSale()
                        ->orderBy('sort_order')
                        ->orderBy('name')
                        ->get(),

                'categories' =>
                    $this->activeGroup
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

                'products' =>
                    $products,

                'prices' => $products->mapWithKeys(fn (Product $product) => [$product->id => app(PriceResolver::class)->resolve($product)])->all(),

                /*
                 * Verbleibender Bestand abzüglich aller
                 * Warenkorb-Reservierungen (null = unbegrenzt).
                 */
                'stock' =>
                    app(StockService::class)
                        ->remainingMap($products),
            ]
        )->layout(
            'components.layouts.self-order'
        );
    }
}
