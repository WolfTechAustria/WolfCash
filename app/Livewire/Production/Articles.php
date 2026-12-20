<?php

namespace App\Livewire\Production;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductionStation;
use App\Services\StockService;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Artikelübersicht für die Küche: Artikel sperren bzw. freigeben und
 * Bestand ändern, ohne Admin-Login. Änderungen gehen sofort live an
 * alle Kassen und landen im Aktivitätsprotokoll.
 */
class Articles extends Component
{
    #[Url]
    public ?int $station = null;

    #[Url(except: '')]
    public string $search = '';

    public function selectStation(?int $stationId): void
    {
        $this->station = $stationId;
    }

    public function block(int $productId): void
    {
        app(StockService::class)->setBlocked($productId, true);
    }

    public function unblock(int $productId): void
    {
        app(StockService::class)->setBlocked($productId, false);
    }

    public function increase(int $productId): void
    {
        $this->adjust($productId, 1);
    }

    public function decrease(int $productId): void
    {
        $this->adjust($productId, -1);
    }

    /**
     * Stückzahl eintippen; leer = unbegrenzt.
     */
    public function setQuantity(int $productId, mixed $quantity): void
    {
        $quantity = trim((string) $quantity);

        if ($quantity !== '' && ! ctype_digit($quantity)) {
            return;
        }

        app(StockService::class)->setQuantity(
            $productId,
            $quantity === '' ? null : min((int) $quantity, 9999)
        );
    }

    public function setUnlimited(int $productId): void
    {
        app(StockService::class)->setQuantity($productId, null);
    }

    private function adjust(int $productId, int $delta): void
    {
        $product = Product::query()->find($productId);

        /*
         * Unbegrenzte Artikel haben keine Stückzahl zum Hoch- oder
         * Runterzählen – dafür die Zahl eintippen.
         */
        if (! $product || $product->isUnlimited()) {
            return;
        }

        app(StockService::class)->setQuantity(
            $productId,
            max(0, (int) $product->available_quantity + $delta)
        );
    }

    /**
     * Live-Signal einer Kasse oder eines anderen Küchengeräts.
     */
    #[On('echo:stock,.stock.changed')]
    public function refreshStock(): void
    {
    }

    public function render()
    {
        $categories = ProductCategory::query()
            ->onSale()
            ->when(
                $this->station !== null,
                fn ($query) => $query->where('production_station_id', $this->station)
            )
            ->with(['products' => fn ($query) => $query
                ->where('is_active', true)
                ->when(
                    trim($this->search) !== '',
                    fn ($query) => $query->where('name', 'like', '%'.trim($this->search).'%')
                )
                ->orderBy('sort_order')
                ->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->filter(fn (ProductCategory $category): bool => $category->products->isNotEmpty())
            ->values();

        $products = $categories->flatMap->products;

        return view('livewire.production.articles', [
            'stations' => ProductionStation::query()->orderBy('name')->get(),
            'categories' => $categories,
            'remaining' => app(StockService::class)->remainingMap($products),
            'blockedCount' => Product::query()->whereNotNull('blocked_at')->count(),
        ])->layout('components.layouts.app');
    }
}
