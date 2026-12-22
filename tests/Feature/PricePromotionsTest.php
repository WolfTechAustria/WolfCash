<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Admin\PricePromotions\Index as PricePromotions;
use App\Livewire\Pos\Index as PosIndex;
use App\Livewire\SelfOrder\Index as SelfOrderIndex;
use App\Models\Club;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricePromotion;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Models\TableOrderSession;
use App\Models\User;
use App\Services\DailyClosingService;
use App\Services\DiscountService;
use App\Services\PaymentService;
use App\Services\PriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Preisaktionen (z. B. Happy Hour) in Kassa, Self-Order und Berichten.
 */
class PricePromotionsTest extends TestCase
{
    use RefreshDatabase;

    private ProductCategory $bar;

    private Product $bier;

    private Product $spritzer;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        // Freitag, 18:00
        Carbon::setTestNow(Carbon::parse('2026-12-18 18:00:00'));

        $group = ProductGroup::create(['name' => 'Getränke']);
        $this->bar = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Bar']);

        $this->bier = Product::create([
            'name' => 'Bier', 'price' => 5, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $this->bar->id,
        ]);

        $this->spritzer = Product::create([
            'name' => 'Spritzer', 'price' => 4, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $this->bar->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function promotion(array $attributes = [], array $products = [], array $categories = []): PricePromotion
    {
        $promotion = PricePromotion::create([
            'name' => 'Happy Hour',
            'is_active' => true,
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'starts_time' => '17:00',
            'ends_time' => '19:00',
            'type' => PricePromotion::TYPE_PRICE,
            'value' => 3,
            ...$attributes,
        ]);

        $promotion->products()->sync(collect($products)->pluck('id'));
        $promotion->categories()->sync(collect($categories)->pluck('id'));

        app(PriceResolver::class)->flush();

        return $promotion;
    }

    private function price(Product $product, ?string $at = null): array
    {
        $resolver = app(PriceResolver::class);
        $resolver->flush();

        return $resolver->resolve($product, $at ? Carbon::parse($at) : null);
    }

    public function test_switched_off_feature_uses_regular_prices(): void
    {
        $this->promotion(['weekdays' => [5]], [$this->bier]);
        \App\Models\Setting::putValue(\App\Support\Features::settingKey(\App\Support\Features::PRICE_PROMOTIONS), false);

        $this->assertSame(5.0, $this->price($this->bier)['price']);
        $this->assertNull($this->price($this->bier)['price_promotion_id']);
    }

    public function test_time_window_weekday_and_validity(): void
    {
        $this->promotion(['weekdays' => [5]], [$this->bier]);

        $this->assertSame(3.0, $this->price($this->bier)['price']);
        $this->assertSame(5.0, $this->price($this->bier)['regular_price']);
        $this->assertSame('Happy Hour', $this->price($this->bier)['promotion_name']);

        // vor/nach dem Fenster, anderer Wochentag, anderes Produkt
        $this->assertSame(5.0, $this->price($this->bier, '2026-12-18 16:59')['price']);
        $this->assertSame(5.0, $this->price($this->bier, '2026-12-18 19:00')['price']);
        $this->assertSame(5.0, $this->price($this->bier, '2026-12-19 18:00')['price']);
        $this->assertSame(4.0, $this->price($this->spritzer)['price']);
        $this->assertNull($this->price($this->spritzer)['price_promotion_id']);

        PricePromotion::query()->update(['valid_until' => '2026-12-17']);
        $this->assertSame(5.0, $this->price($this->bier)['price']);

        PricePromotion::query()->update(['valid_until' => null, 'is_active' => false]);
        $this->assertSame(5.0, $this->price($this->bier)['price']);
    }

    public function test_window_over_midnight_belongs_to_start_day(): void
    {
        $this->promotion(['weekdays' => [5], 'starts_time' => '22:00', 'ends_time' => '02:00'], [$this->bier]);

        $this->assertSame(3.0, $this->price($this->bier, '2026-12-18 23:30')['price']);
        // Samstag 01:00 gehört noch zum Freitag
        $this->assertSame(3.0, $this->price($this->bier, '2026-12-19 01:00')['price']);
        $this->assertSame(5.0, $this->price($this->bier, '2026-12-19 23:30')['price']);
        // Freitag 01:00 gehört zum Donnerstag
        $this->assertSame(5.0, $this->price($this->bier, '2026-12-18 01:00')['price']);
    }

    public function test_category_percent_and_cheapest_wins(): void
    {
        $this->promotion(['name' => '20 % Bar', 'type' => PricePromotion::TYPE_PERCENT, 'value' => 20], [], [$this->bar]);
        $this->promotion(['name' => 'Bier-Aktion', 'value' => 3.5], [$this->bier]);

        $this->assertSame(3.5, $this->price($this->bier)['price']);
        $this->assertSame('Bier-Aktion', $this->price($this->bier)['promotion_name']);
        $this->assertSame(3.2, $this->price($this->spritzer)['price']);
        $this->assertSame('20 % Bar', $this->price($this->spritzer)['promotion_name']);
    }

    public function test_deposit_products_are_never_discounted(): void
    {
        $becher = Product::create([
            'name' => 'Becherpfand', 'price' => 2, 'available_quantity' => -1, 'is_active' => true,
            'product_category_id' => $this->bar->id, 'is_deposit' => true, 'print_mode' => Product::PRINT_NONE,
        ]);

        $this->promotion(['type' => PricePromotion::TYPE_PERCENT, 'value' => 50], [], [$this->bar]);

        $this->assertSame(2.0, $this->price($becher)['price']);
    }

    public function test_pos_books_promotion_price_and_reprices_at_bonieren(): void
    {
        $promotion = $this->promotion([], [$this->bier]);
        $table = Table::create(['number' => '1']);
        $device = Device::create([
            'uuid' => (string) Str::uuid(), 'fingerprint' => (string) Str::uuid(),
            'name' => 'Kellner', 'platform' => 'android', 'status' => DeviceStatus::Approved,
        ]);

        $pos = Livewire::withCookies([EnsureFloorDevice::COOKIE => $device->fingerprint])
            ->test(PosIndex::class)
            ->call('selectTable', $table->id)
            ->assertSee('Happy Hour')
            ->call('addProduct', $this->bier->id)
            ->call('addProduct', $this->spritzer->id);

        // Aktion endet, bevor boniert wird: es gilt der Preis beim Bonieren
        Carbon::setTestNow(Carbon::parse('2026-12-18 19:05:00'));
        app(PriceResolver::class)->flush();

        $pos->call('bonieren')->assertHasNoErrors();

        $item = OrderItem::query()->where('product_id', $this->bier->id)->sole();
        $this->assertEquals(5.0, (float) $item->price);
        $this->assertNull($item->price_promotion_id);

        // Erneut innerhalb der Aktion
        Carbon::setTestNow(Carbon::parse('2026-12-18 18:30:00'));
        app(PriceResolver::class)->flush();

        $pos->call('selectTable', $table->id)->call('addProduct', $this->bier->id)->call('bonieren');

        $promo = OrderItem::query()->where('product_id', $this->bier->id)->where('price_promotion_id', $promotion->id)->sole();
        $this->assertEquals(3.0, (float) $promo->price);
        $this->assertEquals(5.0, (float) $promo->regular_price);
        $this->assertSame('Happy Hour', $promo->promotion_name);
    }

    public function test_self_order_uses_promotion_price(): void
    {
        Setting::putValue(Setting::SELF_ORDERING_ENABLED, true);
        $this->promotion([], [$this->bier]);

        $table = Table::create(['number' => '3', 'self_order_enabled' => true]);
        $session = TableOrderSession::create([
            'table_id' => $table->id, 'token_hash' => hash('sha256', 'tok'), 'token' => 'tok', 'active' => true,
        ]);

        Livewire::test(SelfOrderIndex::class, ['tableSession' => $session])
            ->assertSee('Happy Hour')
            ->call('addProduct', $this->bier->id)
            ->assertSet("cart.{$this->bier->id}.price", 3.0)
            ->assertSet("cart.{$this->bier->id}.regular_price", 5.0)
            ->assertSet("cart.{$this->bier->id}.promotion_name", 'Happy Hour');
    }

    public function test_splits_keep_promotion_discount_and_origin(): void
    {
        $promotion = $this->promotion([], [$this->bier]);
        $device = Device::create([
            'uuid' => (string) Str::uuid(), 'fingerprint' => (string) Str::uuid(),
            'name' => 'Kellner', 'platform' => 'android', 'status' => DeviceStatus::Approved,
        ]);
        $table = Table::create(['number' => '1']);
        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_OPEN]);
        $item = OrderItem::create([
            'order_id' => $order->id, 'product_id' => $this->bier->id, 'quantity' => 4, 'price' => 3,
            'regular_price' => 5, 'price_promotion_id' => $promotion->id, 'promotion_name' => 'Happy Hour',
            'device_id' => $device->id,
        ]);
        $order->recalculateTotal();

        app(DiscountService::class)->apply($order, [$item->id => 3], 10, 'Stammgast');
        $discounted = OrderItem::query()->whereNotNull('discount_percent')->sole();
        $this->assertSame('Happy Hour', $discounted->promotion_name);
        $this->assertEquals(5.0, (float) $discounted->regular_price);

        app(PaymentService::class)->paySelection($order->fresh(), [$discounted->id => 1], 'cash');

        $paid = OrderItem::query()->whereNotNull('paid_at')->sole();
        $this->assertSame($promotion->id, $paid->price_promotion_id);
        $this->assertSame(10, (int) $paid->discount_percent);
        $this->assertSame('Stammgast', $paid->discount_reason);
        $this->assertSame($device->id, $paid->device_id);
    }

    public function test_promotions_appear_in_daily_closing(): void
    {
        $promotion = $this->promotion([], [$this->bier]);
        $table = Table::create(['number' => '1']);
        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_OPEN]);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $this->bier->id, 'quantity' => 4, 'price' => 3,
            'regular_price' => 5, 'price_promotion_id' => $promotion->id, 'promotion_name' => 'Happy Hour',
        ]);
        $order->recalculateTotal();
        app(PaymentService::class)->payRemaining($order->fresh(), 'cash');

        $closing = app(DailyClosingService::class)->close(today());

        $this->assertEquals(8.0, (float) $closing->snapshot['summary']['promotion_savings']);
        $this->assertSame('Happy Hour', $closing->snapshot['promotions'][0]['name']);
        $this->assertSame(4, (int) $closing->snapshot['promotions'][0]['quantity']);
        $this->assertEquals(12.0, (float) $closing->snapshot['promotions'][0]['revenue']);
    }

    public function test_admin_page_creates_and_club_admin_is_limited(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        $this->get(route('admin.price-promotions'))->assertOk()->assertSee('Preisaktionen');

        Livewire::test(PricePromotions::class)
            ->set('name', 'Feierabend-Bier')
            ->set('weekdays', ['5', '6'])
            ->set('startsTime', '17:00')
            ->set('endsTime', '19:00')
            ->set('type', PricePromotion::TYPE_PERCENT)
            ->set('value', '25')
            ->set('categoryIds', [(string) $this->bar->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Läuft gerade');

        $promotion = PricePromotion::sole();
        $this->assertSame([5, 6], array_map('intval', $promotion->weekdays));
        $this->assertSame(3.75, $this->price($this->bier)['price']);

        Livewire::test(PricePromotions::class)
            ->set('name', '')
            ->set('value', '')
            ->call('save')
            ->assertHasErrors(['name', 'value']);

        // Vereins-Admin sieht fremde Aktionen nicht
        $musik = Club::create(['name' => 'Musikverein']);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $musik->id]));

        Livewire::test(PricePromotions::class)->assertDontSee('Feierabend-Bier');
    }
}
