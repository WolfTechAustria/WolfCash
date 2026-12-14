<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientStockException;
use App\Livewire\Production\Articles;
use App\Livewire\Production\Index as ProductionIndex;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductionStation;
use App\Services\DailyClosingService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductionArticlesTest extends TestCase
{
    use RefreshDatabase;

    private ProductionStation $kitchen;

    private ProductionStation $bar;

    protected function setUp(): void
    {
        parent::setUp();

        config(['printing.driver' => 'simulation']);

        $this->kitchen = ProductionStation::create(['name' => 'Küche']);
        $this->bar = ProductionStation::create(['name' => 'Bar']);
    }

    private function product(string $name, int $quantity = -1, ?ProductionStation $station = null): Product
    {
        $category = ProductCategory::create([
            'product_group_id' => ProductGroup::firstOrCreate(['name' => 'Karte'])->id,
            'production_station_id' => ($station ?? $this->kitchen)->id,
            'name' => $name.' Kategorie',
        ]);

        return Product::create([
            'name' => $name,
            'price' => 10,
            'available_quantity' => $quantity,
            'is_active' => true,
            'print_mode' => Product::PRINT_GROUPED,
            'product_category_id' => $category->id,
        ]);
    }

    public function test_kitchen_can_block_and_unblock_without_losing_stock(): void
    {
        $product = $this->product('Gulasch', 12);

        Livewire::test(Articles::class)
            ->call('block', $product->id)
            ->assertSee('Gesperrt seit');

        $product->refresh();
        $this->assertTrue($product->isBlocked());
        $this->assertTrue($product->isSoldOut());
        $this->assertSame(12, (int) $product->available_quantity);

        Livewire::test(Articles::class)->call('unblock', $product->id);

        $product->refresh();
        $this->assertFalse($product->isBlocked());
        $this->assertSame(12, (int) $product->available_quantity);

        $this->assertDatabaseHas('activity_logs', [
            'event' => ActivityLog::PRODUCT_AVAILABILITY_CHANGED,
            'description' => 'Gulasch gesperrt',
        ]);
    }

    public function test_blocked_product_cannot_be_reserved_or_booked(): void
    {
        $product = $this->product('Schnitzel');
        $stock = app(StockService::class);

        $this->assertSame(2, $stock->reserve('pos:a', $product->id, 2));

        $stock->setBlocked($product->id, true);
        $product->refresh();

        $this->assertSame([$product->id => 0], $stock->remainingMap([$product]));
        $this->assertSame(0, $stock->availableFor($product, 'pos:a'));
        $this->assertSame(0, $stock->reserve('pos:a', $product->id, 3));

        $this->expectException(InsufficientStockException::class);
        $stock->consume([['id' => $product->id, 'quantity' => 1]], 'pos:a');
    }

    public function test_paid_self_order_still_books_blocked_product(): void
    {
        $product = $this->product('Schnitzel', 5);
        $stock = app(StockService::class);
        $stock->setBlocked($product->id, true);

        $stock->consume([['id' => $product->id, 'quantity' => 1]], null, strict: false);

        $this->assertSame(4, (int) $product->fresh()->available_quantity);
    }

    public function test_stock_can_be_changed(): void
    {
        $product = $this->product('Knödel', 3);

        $page = Livewire::test(Articles::class)
            ->call('increase', $product->id)
            ->call('increase', $product->id)
            ->call('decrease', $product->id);
        $this->assertSame(4, (int) $product->fresh()->available_quantity);

        $page->call('setQuantity', $product->id, '20');
        $this->assertSame(20, (int) $product->fresh()->available_quantity);

        $page->call('setQuantity', $product->id, 'abc');
        $this->assertSame(20, (int) $product->fresh()->available_quantity);

        $page->call('setUnlimited', $product->id);
        $this->assertTrue($product->fresh()->isUnlimited());

        $page->call('increase', $product->id)->call('decrease', $product->id);
        $this->assertTrue($product->fresh()->isUnlimited());

        $page->call('setQuantity', $product->id, '0')->assertSee('Ausverkauft');
        $this->assertTrue($product->fresh()->isSoldOut());
    }

    public function test_station_filter_and_search(): void
    {
        $this->product('Gulasch');
        $this->product('Spritzer', -1, $this->bar);

        Livewire::test(Articles::class)
            ->assertSee('Gulasch')
            ->assertSee('Spritzer')
            ->call('selectStation', $this->bar->id)
            ->assertDontSee('Gulasch')
            ->assertSee('Spritzer')
            ->call('selectStation', null)
            ->set('search', 'gul')
            ->assertSee('Gulasch')
            ->assertDontSee('Spritzer');
    }

    public function test_monitor_shows_blocked_count(): void
    {
        $product = $this->product('Gulasch');

        Livewire::test(ProductionIndex::class)->assertDontSee('gesperrt');

        app(StockService::class)->setBlocked($product->id, true);

        Livewire::test(ProductionIndex::class)->assertSee('1 gesperrt');
    }

    public function test_daily_closing_lifts_blocks_of_that_day(): void
    {
        $yesterdays = $this->product('Gulasch');
        $todays = $this->product('Schnitzel');

        $yesterdays->forceFill(['blocked_at' => now()->subDay()->setTime(20, 0)])->save();
        $todays->forceFill(['blocked_at' => now()->setTime(0, 30)])->save();

        app(DailyClosingService::class)->close(today()->subDay());

        $this->assertFalse($yesterdays->fresh()->isBlocked());
        $this->assertTrue($todays->fresh()->isBlocked());
    }
}
