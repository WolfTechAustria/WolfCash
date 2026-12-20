<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Http\Middleware\EnsureFloorDevice;
use App\Livewire\Admin\CashCounts\Index as CashCounts;
use App\Livewire\Admin\Helpers\Index as Helpers;
use App\Livewire\Pos\Checkout;
use App\Livewire\Pos\Index as PosIndex;
use App\Models\CashCount;
use App\Models\Club;
use App\Models\Device;
use App\Models\Helper;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Services\CashCountService;
use App\Services\ClubSettlement;
use App\Services\DailyClosingPdf;
use App\Services\DailyClosingService;
use App\Services\DailySummaryReport;
use App\Services\DiscountService;
use App\Services\PaymentService;
use App\Exceptions\PaymentRejectedException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Festbetrieb: Pfand, Rabatte, Helfer-Verpflegung und Kassensturz.
 */
class FestivalOperationsTest extends TestCase
{
    use RefreshDatabase;

    private Product $becher;

    private Product $bier;

    private Product $wurst;

    private ProductGroup $drinks;

    private ProductGroup $food;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Setting::putValue(Setting::RECEIPT_AUTOMATIC_PRINTING_ENABLED, false);

        $this->drinks = ProductGroup::create(['name' => 'Getränke']);
        $this->food = ProductGroup::create(['name' => 'Essen']);

        $bar = ProductCategory::create(['product_group_id' => $this->drinks->id, 'name' => 'Bar']);
        $grill = ProductCategory::create(['product_group_id' => $this->food->id, 'name' => 'Grill']);

        $this->becher = Product::create([
            'name' => 'Becherpfand', 'price' => 2, 'available_quantity' => -1, 'is_active' => true,
            'product_category_id' => $bar->id, 'is_deposit' => true, 'print_mode' => Product::PRINT_NONE,
        ]);

        $this->bier = Product::create([
            'name' => 'Bier', 'price' => 5, 'available_quantity' => -1, 'is_active' => true,
            'product_category_id' => $bar->id, 'deposit_product_id' => $this->becher->id,
        ]);

        $this->wurst = Product::create([
            'name' => 'Bratwurst', 'price' => 4, 'available_quantity' => -1, 'is_active' => true,
            'product_category_id' => $grill->id,
        ]);

        $this->device = Device::create([
            'uuid' => (string) Str::uuid(),
            'fingerprint' => (string) Str::uuid(),
            'name' => 'Kellner Anna',
            'platform' => 'android',
            'status' => DeviceStatus::Approved,
        ]);
    }

    private function pos()
    {
        return Livewire::withCookies([EnsureFloorDevice::COOKIE => $this->device->fingerprint])->test(PosIndex::class);
    }

    private function checkout(Table $table)
    {
        return Livewire::withCookies([EnsureFloorDevice::COOKIE => $this->device->fingerprint])
            ->test(Checkout::class, ['table' => $table->fresh()]);
    }

    private function openOrder(Table $table, array $lines): Order
    {
        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_OPEN]);

        foreach ($lines as [$product, $quantity, $price]) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $quantity,
                'price' => $price ?? $product->price,
                'status' => OrderItem::STATUS_PENDING,
                'device_id' => $this->device->id,
            ]);
        }

        $order->recalculateTotal();

        return $order;
    }

    /* ---------------- Pfand ---------------- */

    public function test_deposit_is_added_automatically_and_follows_quantity(): void
    {
        $table = Table::create(['number' => '1']);

        $pos = $this->pos()
            ->call('selectTable', $table->id)
            ->call('addProduct', $this->bier->id)
            ->call('addProduct', $this->bier->id)
            ->call('addProduct', $this->wurst->id);

        $cart = $pos->get('cart');
        $this->assertSame(2, $cart['dep'.$this->becher->id]['quantity']);
        $this->assertEqualsWithDelta(18.0, $pos->instance()->total, 0.001);

        $beerLine = collect($cart)->search(fn ($line) => (int) $line['id'] === $this->bier->id && empty($line['is_deposit']));
        $pos->call('removeProduct', $beerLine);
        $this->assertSame(1, $pos->get('cart')['dep'.$this->becher->id]['quantity']);

        // Pfandzeile selbst lässt sich nicht ändern
        $pos->call('increaseProduct', 'dep'.$this->becher->id);
        $this->assertSame(1, $pos->get('cart')['dep'.$this->becher->id]['quantity']);

        $pos->call('bonieren');

        $deposit = OrderItem::query()->where('product_id', $this->becher->id)->sole();
        $this->assertTrue($deposit->is_deposit);
        $this->assertSame(1, $deposit->quantity);
    }

    public function test_deposit_return_alone_is_paid_out_in_cash_only(): void
    {
        $table = Table::create(['number' => '2']);

        $this->pos()
            ->call('selectTable', $table->id)
            ->call('openDepositReturn')
            ->set('depositReturnQuantity', '3')
            ->call('addDepositReturn')
            ->call('bonieren');

        $return = OrderItem::query()->sole();
        $this->assertTrue($return->is_deposit);
        $this->assertEqualsWithDelta(-2.0, (float) $return->price, 0.001);

        $order = Order::query()->sole();
        $this->assertSame(Order::STATUS_OPEN, $order->status, 'Auszahlung ist noch offen');

        $checkout = $this->checkout($table);
        $this->assertEqualsWithDelta(-6.0, $checkout->instance()->openAmount, 0.001);

        // Karte geht bei Auszahlung nicht
        $this->expectRejected(fn () => app(PaymentService::class)->payRemaining($order, Payment::CARD));

        $checkout->call('payOpen', 'cash')->assertSet('paymentFinished', true);

        $payment = Payment::query()->sole();
        $this->assertEqualsWithDelta(-6.0, (float) $payment->amount, 0.001);
        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
    }

    public function test_deposit_return_is_netted_with_new_order_and_reports_exclude_deposit(): void
    {
        $table = Table::create(['number' => '3']);

        // 2 Bier (+2 Pfand), 2 Becher zurück
        $order = $this->openOrder($table, [
            [$this->bier, 2, null],
            [$this->becher, 2, null],
            [$this->becher, 2, -2],
        ]);

        $this->checkout($table)->call('payOpen', 'cash')->assertSet('paymentFinished', true);

        $payment = Payment::query()->sole();
        $this->assertEqualsWithDelta(10.0, (float) $payment->amount, 0.001);

        $report = app(DailySummaryReport::class)->build(today());
        $this->assertEqualsWithDelta(10.0, $report['summary']['gross_amount'], 0.001);
        $this->assertEqualsWithDelta(10.0, $report['summary']['paid_amount'], 0.001);
        $this->assertEqualsWithDelta(10.0, $report['summary']['cash_amount'], 0.001);
        $this->assertEqualsWithDelta(4.0, $report['summary']['deposit_collected'], 0.001);
        $this->assertEqualsWithDelta(4.0, $report['summary']['deposit_returned'], 0.001);
        $this->assertEqualsWithDelta(0.0, $report['summary']['deposit_balance'], 0.001);

        $closing = app(DailyClosingService::class)->close(today());
        $this->assertEqualsWithDelta(10.0, (float) $closing->paid_amount, 0.001);
        $this->assertEqualsWithDelta(4.0, $closing->snapshot['summary']['deposit_collected'], 0.001);
        $this->assertNotEmpty(app(DailyClosingPdf::class)->render($closing));
    }

    public function test_deposit_stays_with_collecting_club_and_is_not_settled(): void
    {
        $musik = Club::create(['name' => 'Musikverein']);
        $musikDevice = Device::create([
            'uuid' => (string) Str::uuid(), 'fingerprint' => (string) Str::uuid(), 'name' => 'Musik-Kassa',
            'platform' => 'android', 'status' => DeviceStatus::Approved, 'club_id' => $musik->id,
        ]);

        $table = Table::create(['number' => '4']);
        $order = Order::create(['table_id' => $table->id, 'status' => Order::STATUS_PAID]);
        $payment = Payment::create(['order_id' => $order->id, 'amount' => 7, 'payment_method' => Payment::CASH, 'club_id' => $musik->id, 'device_id' => $musikDevice->id]);

        // Bier gehört dem Standardverein, kassiert hat der Musikverein
        foreach ([[$this->bier, 5], [$this->becher, 2]] as [$product, $price]) {
            OrderItem::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 1, 'price' => $price, 'status' => 'pending', 'paid_at' => now(), 'payment_id' => $payment->id]);
        }

        $settlement = app(ClubSettlement::class)->build(Payment::with('items')->get());
        $rows = collect($settlement['clubs'])->keyBy('id');

        $this->assertEqualsWithDelta(2.0, $rows[$musik->id]['deposit'], 0.001);
        $this->assertEqualsWithDelta(5.0, $rows[Club::defaultId()]['revenue'], 0.001);
        $this->assertEqualsWithDelta(5.0, $settlement['transfers'][0]['amount'], 0.001, 'Nur der Umsatz wird verrechnet, nicht das Pfand');
    }

    /* ---------------- Rabatte ---------------- */

    public function test_discount_on_partial_quantity_splits_item_and_requires_reason(): void
    {
        $table = Table::create(['number' => '5']);
        $order = $this->openOrder($table, [[$this->wurst, 3, null]]);
        $item = $order->items()->sole();

        $checkout = $this->checkout($table)
            ->call('addToPayment', $item->id)
            ->call('openDiscount')
            ->set('discountPercent', '50')
            ->set('discountReason', '')
            ->call('applyDiscount')
            ->assertHasErrors('discountReason');

        $checkout->set('discountReason', 'Reklamation')->call('applyDiscount')->assertSet('showDiscount', false);

        $items = $order->items()->orderBy('id')->get();
        $this->assertCount(2, $items);
        $this->assertSame(2, $items[0]->quantity);
        $this->assertNull($items[0]->list_price);
        $this->assertSame(1, $items[1]->quantity);
        $this->assertEqualsWithDelta(2.0, (float) $items[1]->price, 0.001);
        $this->assertEqualsWithDelta(4.0, (float) $items[1]->list_price, 0.001);
        $this->assertSame('Reklamation', $items[1]->discount_reason);
        $this->assertEqualsWithDelta(10.0, (float) $order->fresh()->total, 0.001);

        $report = app(DailySummaryReport::class)->build(today());
        $this->assertEqualsWithDelta(2.0, $report['summary']['discount_amount'], 0.001);
        $this->assertSame('Reklamation', $report['discounts'][0]['reason']);
    }

    public function test_full_free_drink_settles_order_as_paid(): void
    {
        $table = Table::create(['number' => '6']);
        $order = $this->openOrder($table, [[$this->wurst, 1, null]]);

        app(DiscountService::class)->apply($order, [$order->items()->value('id') => 1], 100, 'Musiker');

        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);
        $this->assertSame('free', $table->fresh()->status);
    }

    public function test_deposit_cannot_be_discounted(): void
    {
        $table = Table::create(['number' => '7']);
        $order = $this->openOrder($table, [[$this->becher, 1, null]]);

        $this->expectRejected(fn () => app(DiscountService::class)->apply($order, [$order->items()->value('id') => 1], 50, 'Test'));
    }

    /* ---------------- Helfer ---------------- */

    public function test_helper_with_amount_allowance_is_found_by_backstage_code_and_limited(): void
    {
        $helper = Helper::create([
            'name' => 'Max Helfer', 'code' => 'BACKSTAGE-4711', 'allowance_type' => Helper::ALLOWANCE_AMOUNT,
            'daily_allowance' => 10, 'is_active' => true,
        ]);

        $table = Table::create(['number' => '8']);
        $order = $this->openOrder($table, [[$this->bier, 1, null], [$this->wurst, 2, null]]);
        $items = $order->items()->get()->keyBy('product_id');

        $checkout = $this->checkout($table)
            ->call('openHelper')
            ->call('findHelper', " backstage-4711\n")
            ->assertSet('helperId', $helper->id)
            ->call('addToPayment', $items[$this->bier->id]->id)
            ->call('addToPayment', $items[$this->wurst->id]->id)
            ->call('payHelper', 'selected');

        $payment = Payment::query()->sole();
        $this->assertSame(Payment::HELPER, $payment->payment_method);
        $this->assertSame($helper->id, $payment->helper_id);
        $this->assertEqualsWithDelta(9.0, (float) $payment->amount, 0.001);

        // Nur noch 1 € übrig: zweite Wurst geht nicht
        $checkout->call('openHelper')
            ->call('selectHelper', $helper->id)
            ->call('payHelper', 'remaining')
            ->assertHasErrors('helper');

        $this->assertSame(1, Payment::query()->count());

        // Kein Geld: nicht in der Verrechnung, aber getrennt ausgewiesen
        $report = app(DailySummaryReport::class)->build(today());
        $this->assertEqualsWithDelta(9.0, $report['summary']['helper_amount'], 0.001);
        $this->assertSame('Max Helfer', $report['helpers'][0]['name']);
    }

    public function test_helper_item_allowance_per_product_group(): void
    {
        $helper = Helper::create([
            'name' => 'Lisa', 'code' => Helper::generateCode(), 'allowance_type' => Helper::ALLOWANCE_ITEMS, 'is_active' => true,
        ]);
        $helper->allowances()->create(['product_group_id' => $this->food->id, 'quantity' => 1]);

        $table = Table::create(['number' => '9']);
        $order = $this->openOrder($table, [[$this->wurst, 2, null]]);
        $itemId = $order->items()->value('id');

        $this->expectRejected(fn () => app(PaymentService::class)->paySelection($order, [$itemId => 2], Payment::HELPER, helperId: $helper->id));

        $payment = app(PaymentService::class)->paySelection($order->fresh(), [$itemId => 1], Payment::HELPER, helperId: $helper->id);
        $this->assertNotNull($payment);

        // Getränke sind nicht im Kontingent
        $drinkOrder = $this->openOrder(Table::create(['number' => '10']), [[$this->wurst, 1, 0.5]]);
        $this->expectRejected(fn () => app(PaymentService::class)->payRemaining($drinkOrder, Payment::HELPER, helperId: $helper->id));
    }

    public function test_helper_booking_rejects_deposit(): void
    {
        $helper = Helper::create(['name' => 'Tom', 'code' => 'T-1', 'allowance_type' => Helper::ALLOWANCE_UNLIMITED, 'is_active' => true]);
        $order = $this->openOrder(Table::create(['number' => '11']), [[$this->bier, 1, null], [$this->becher, 1, null]]);

        $this->expectRejected(fn () => app(PaymentService::class)->payRemaining($order, Payment::HELPER, helperId: $helper->id));
    }

    public function test_admin_creates_helper_with_generated_code_and_card_pdf(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        Livewire::test(Helpers::class)
            ->set('name', 'Eva')
            ->set('allowanceType', Helper::ALLOWANCE_AMOUNT)
            ->set('dailyAllowance', '12,50')
            ->call('save')
            ->assertHasNoErrors();

        $helper = Helper::query()->sole();
        $this->assertStringStartsWith('WCH-', $helper->code);
        $this->assertEqualsWithDelta(12.5, (float) $helper->daily_allowance, 0.001);

        Livewire::test(Helpers::class)
            ->call('downloadCards', $helper->id)
            ->assertFileDownloaded('helferkarte-'.$helper->id.'.pdf');

        // Vorhandener Code (Backstage-Karte) darf nicht doppelt vergeben werden
        Livewire::test(Helpers::class)
            ->set('name', 'Doppelt')
            ->call('useScannedCode', $helper->code)
            ->set('dailyAllowance', '5')
            ->call('save')
            ->assertHasErrors('code');
    }

    public function test_club_admin_only_sees_own_helpers(): void
    {
        $musik = Club::create(['name' => 'Musikverein']);
        Helper::create(['name' => 'Feuerwehr-Helfer', 'code' => 'F-1', 'allowance_type' => Helper::ALLOWANCE_UNLIMITED]);
        $own = Helper::create(['name' => 'Musik-Helfer', 'code' => 'M-1', 'allowance_type' => Helper::ALLOWANCE_UNLIMITED, 'club_id' => $musik->id]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $musik->id]));

        Livewire::test(Helpers::class)
            ->assertViewHas('helpers', fn ($helpers) => $helpers->pluck('id')->all() === [$own->id]);
    }

    /* ---------------- Kassensturz ---------------- */

    public function test_cash_count_expected_from_float_and_cash_sales_with_periods(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin);

        $service = app(CashCountService::class);
        $key = $service->key($this->device->id, null);

        $service->issueFloat($key, today(), 100, $admin);

        $table = Table::create(['number' => '12']);
        $this->openOrder($table, [[$this->wurst, 5, null]]);
        $this->checkout($table)->call('payOpen', 'cash');

        $holder = $service->holder($key, today());
        $this->assertEqualsWithDelta(20.0, $holder['cash_sales'], 0.001);
        $this->assertEqualsWithDelta(120.0, $holder['expected'], 0.001);

        Livewire::test(CashCounts::class)
            ->call('openCount', $key)
            ->set('denominations.10000', '1')
            ->set('denominations.1000', '1')
            ->set('denominations.500', '1')
            ->assertSet('countKey', $key)
            ->call('saveCount');

        $count = CashCount::query()->sole();
        $this->assertEqualsWithDelta(115.0, (float) $count->counted_amount, 0.001);
        $this->assertEqualsWithDelta(-5.0, (float) $count->difference, 0.001);

        // Neuer Zeitraum: bisherige Barzahlungen zählen nicht mehr
        $this->travel(1)->minutes();
        $holder = $service->holder($key, today());
        $this->assertEqualsWithDelta(0.0, $holder['expected'], 0.001);

        Livewire::test(CashCounts::class)
            ->call('downloadPdf', $count->id)
            ->assertFileDownloaded('kassensturz-'.today()->format('Y-m-d').'-'.$count->id.'.pdf');

        $closing = app(DailyClosingService::class)->close(today());
        $this->assertEqualsWithDelta(-5.0, $closing->snapshot['summary']['cash_difference'], 0.001);
        $this->assertSame('Kellner Anna', $closing->snapshot['cash_counts'][0]['name']);
    }

    public function test_cash_count_page_lists_approved_devices_for_float(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STAFF]));

        Livewire::test(CashCounts::class)
            ->assertSee('Kellner Anna')
            ->call('openFloat', 'd'.$this->device->id)
            ->set('floatAmount', '150,00')
            ->call('saveFloat')
            ->assertHasNoErrors();

        $this->assertEqualsWithDelta(150.0, (float) CashCount::query()->sole()->opening_float, 0.001);
    }

    private function expectRejected(callable $callback): void
    {
        try {
            $callback();
        } catch (PaymentRejectedException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('PaymentRejectedException erwartet.');
    }
}
